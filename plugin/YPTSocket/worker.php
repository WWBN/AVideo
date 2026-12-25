<?php

require_once __DIR__ . '/YPTSocketCodeWatcher.php';
$codeWatcher = new YPTSocketCodeWatcher(dirname(__DIR__, 2) . '/');
$retireDeadline = null;
$parentRespawns = false;

require_once dirname(__FILE__) . '/../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/YPTSocket/functions.php';

if (ob_get_level() > 0) {
    ob_end_flush();
}

// 🔒 Força modo bloqueante para aguardar dados no STDIN
$stdin = fopen("php://stdin", "r");
stream_set_blocking($stdin, true);

// Log de inicialização
echo json_encode([
    "error" => false,
    "msg" => "PHP Worker started",
    "response" => null
]) . PHP_EOL;

global $SystemAPIs;

if (empty($SystemAPIs)) {
    $SystemAPIs = getSystemAPIs();
    $SystemPluginsAPIs = $SystemAPIs['plugins'];
}
while (true) {
    $readLength = null;
    // Check after every reply, including errors, before blocking for another request.
    if ($parentRespawns && ($retireDeadline !== null || $codeWatcher->hasChanged())) {
        // PHPWorker.js can dispatch the next request immediately. Drain for at most one second.
        $now = hrtime(true);
        if ($retireDeadline === null) {
            // A readable pipe may contain only part of a request. Never block waiting for its newline.
            if (PHP_OS_FAMILY !== 'Windows' && !stream_set_blocking($stdin, false)) {
                break;
            }
            $retireDeadline = $now + 1000000000;
            $partialInput = '';
        }
        $read = [$stdin];
        $write = $except = null;
        // Allow an in-flight line the remaining drain budget, but wait only 50 ms for a new one.
        $wait = (int) (($retireDeadline - $now) / 1000);
        if ($partialInput === '') {
            $wait = min(50000, $wait);
        }
        if ($wait <= 0) {
            break;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            // Windows pipes cannot switch to non-blocking mode. Node may have sent its next
            // request already. Read at most the buffered or currently available bytes.
            $until = $now + $wait * 1000;
            do {
                $available = stream_get_meta_data($stdin)['unread_bytes'] ?: (fstat($stdin)['size'] ?? 0);
                if ($available > 0) {
                    break;
                }
                usleep(1000);
            } while (hrtime(true) < $until);
            if ($available <= 0) {
                break;
            }
            $readLength = $available + 1;
        } elseif (stream_select($read, $write, $except, 0, $wait) !== 1) {
            break;
        }
    }

    // Lê a linha do STDIN (bloqueia até que algo chegue)
    $input = fgets($stdin, $readLength);

    if ($input === false) {
        if (feof($stdin)) {
            break;
        }
        // A temporary read failure must not strand a parent that cannot respawn us.
        usleep(10000);
        continue;
    }
    if ($retireDeadline !== null) {
        $partialInput .= $input;
        if (!str_ends_with($input, "\n")) {
            continue;
        }
        $input = $partialInput;
        $partialInput = '';
    }

    $input = trim($input);

    //fwrite(STDERR, "📥 INPUT: {$input}\n");

    // Se receber "exit", finaliza o loop
    if ($input === "exit") {
        echo json_encode([
            "error" => false,
            "msg" => "Shutting down",
            "response" => null
        ]) . PHP_EOL;
        break;
    }

    // Tenta decodificar JSON e validar campos
    $data = json_decode($input, true);
    if (!$data || !isset($data["id"], $data["action"])) {
        echo json_encode([
            "id" => $data["id"] ?? null,
            "error" => true,
            "msg" => "Invalid JSON or missing fields",
            "response" => null
        ]) . PHP_EOL;
        flush();
        continue;
    }
    // Only a PHPWorker.js that sends <time>-<sequence> ids starts a new worker after this one exits. Older AVideo-Socket
    // checkouts and AVideo-NodeAPIBoost send digits only and spawn it once: retiring there would stop their service.
    $parentRespawns = $parentRespawns || (is_string($data["id"]) && preg_match('/^\d+-\d+$/D', $data["id"]));
    if(!empty($data['headers']) && !empty($data['headers']['Authorization'])){
        if(preg_match('/Bearer\s(\S+)/', $data['headers']['Authorization'], $matches)) {
            $_REQUEST['APISecret'] = $matches[1];
        }
    }
    //fwrite(STDERR, "📥 INPUT: {$input} ".json_encode($_REQUEST).PHP_EOL);
    $result = null;
    $error = false;
    $msg = "";
    // Tenta executar a ação solicitada
    try {
        switch ($data["action"]) {
            case "deviceIdToObject":
                $result = deviceIdToObject($data["yptDeviceId"]);
                if (!$result) {
                    $error = true;
                    $msg = "User not found";
                }
                break;

            case "SocketDataObj":
                if (empty($global['SocketDataObj'])) {
                    $global['SocketDataObj'] = AVideoPlugin::getDataObject("YPTSocket");
                    $global['SocketDataObj']->serverVersion = YPTSocket::getServerVersion();
                }
                $result = $global['SocketDataObj'];
                if (!$result) {
                    $error = true;
                    $msg = "SocketDataObj not found";
                }
                break;

            case "getNameIdentificationById":
                $userId = intval($data["users_id"]);
                $result = User::getNameIdentificationById($userId);
                if (!$result) {
                    $error = true;
                    $msg = "User not found";
                }
                break;

            case "getDecryptedInfo":
                $result = getDecryptedInfo($data["token"]);
                break;
            case "APIList":
                $result = $SystemPluginsAPIs;
                break;
            case "API":
                $plugin = $data["plugin"];
                $method = $data["method"];
                $params = $data["params"];

                if (empty($SystemPluginsAPIs[$plugin])) {
                    $error = true;
                    $msg = "Invalid plugin";
                } else if (empty($SystemPluginsAPIs[$plugin][$method])) {
                    $error = true;
                    $msg = "Invalid method";
                } else {
                    $p = AVideoPlugin::loadPluginIfEnabled($plugin);
                    if ($p) {
                        $exec = "try {\$result = \$p->{$method}({$params}); } catch (\Throwable \$th) {\$error = true;\$msg = \$th->getMessage();}";
                        eval($exec);
                    }
                    unset($p);
                }

                break;

            default:
                $error = true;
                $msg = "Unknown action";
        }
    } catch (Exception $e) {
        $error = true;
        $msg = "Internal Server Error: " . $e->getMessage();
    }

    // Retorno ao Node.js
    $response = json_encode([
        "id" => $data["id"],
        "error" => $error,
        "msg" => $msg,
        "response" => $result,
        "headers" => $data["headers"] ?? null
    ]) . PHP_EOL;

    echo $response;
    $_REQUEST['APISecret'] = null;
    //fwrite(STDERR, "📤 OUTPUT: {$response}\n");
    flush();
}

// Encerra leitura do STDIN
fclose($stdin);
_error_log("🛑 [PHP Worker] Worker has stopped.");

/**
 * Exemplo de função auxiliar para buscar um usuário no banco
 * (caso seja necessária)
 */
function getUserFromDatabase($userId)
{
    global $db; // Assume que $db é PDO
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}
