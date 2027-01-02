<?php
require_once __DIR__ . '/../../videos/configuration.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');

$videos_id = (int) filter_input(INPUT_GET, 'videos_id', FILTER_VALIDATE_INT);
if ($videos_id < 1) {
    forbiddenPage(__('Videos ID is required'));
}
if (!AVideoPlugin::isEnabledByName('AI')) {
    forbiddenPage(__('AI plugin is disabled'));
}
require_once __DIR__ . '/AI.php';
if (!AI::canUseAI()) {
    forbiddenPage(__('You cannot use AI'));
}
if (!Video::canEdit($videos_id)) {
    forbiddenPage(__('You cannot edit this video'));
}

function aiDraftText($value, $limit)
{
    if (!is_string($value)) {
        return '';
    }
    $text = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');
    return mb_substr($text, 0, $limit, 'UTF-8');
}

function aiStoredDraft($videos_id)
{
    setRowCount(100);
    setDefaultSort('sortDate', 'DESC');
    $rows = Ai_responses::getAllBasicFromVideo($videos_id) ?: [];
    usort($rows, static function ($a, $b) {
        return [$b['created'] ?? '', (int) ($b['id'] ?? 0)] <=> [$a['created'] ?? '', (int) ($a['id'] ?? 0)];
    });
    foreach ($rows as $row) {
        $titles = $row['videoTitles'] ?? [];
        $title = '';
        if (is_array($titles)) {
            foreach ($titles as $option) {
                if (is_string($option)) {
                    $title = aiDraftText(htmlspecialchars_decode($option, ENT_QUOTES), 255);
                    if ($title !== '') {
                        break;
                    }
                }
            }
        }
        if ($title === '') {
            continue;
        }
        foreach (['professionalDescription', 'casualDescription', 'shortSummary', 'metaDescription'] as $field) {
            if (!is_string($row[$field] ?? null)) {
                continue;
            }
            $description = aiDraftText(htmlspecialchars_decode($row[$field], ENT_QUOTES), 5000);
            if ($description !== '') {
                return ['error' => false, 'source' => 'ai', 'title' => $title, 'description' => $description];
            }
        }
    }

    // getTranscriptionText already decodes the stored HTML entities.
    $text = aiDraftText(Ai_responses::getTranscriptionText($videos_id), 301);
    if ($text === '') {
        return ['error' => true, 'code' => 'nodata', 'msg' => __('No AI result or transcript is stored for this video yet.')];
    }
    if (mb_strlen($text, 'UTF-8') > 300) {
        $boundary = mb_strrpos($text, ' ', 0, 'UTF-8');
        $text = mb_substr($text, 0, $boundary === false ? 300 : $boundary, 'UTF-8') . '…';
    }
    $title = $text;
    if (mb_strlen($title, 'UTF-8') > 65) {
        $title = mb_substr($title, 0, 66, 'UTF-8');
        $boundary = mb_strrpos($title, ' ', 0, 'UTF-8');
        $title = mb_substr($title, 0, $boundary === false ? 65 : $boundary, 'UTF-8');
    }
    $title = preg_replace('/[ .,;:…-]+$/u', '', $title);
    return ['error' => false, 'source' => 'transcript', 'title' => $title, 'description' => $text];
}

try {
    $response = aiStoredDraft($videos_id);
} catch (Throwable $th) {
    _error_log($th->getMessage(), AVideoLog::$ERROR);
    $response = ['error' => true, 'msg' => __('Could not load a draft. Please try again.')];
}
echo json_encode($response, JSON_INVALID_UTF8_SUBSTITUTE);
