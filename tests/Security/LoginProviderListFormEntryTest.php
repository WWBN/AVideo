<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * AVideoPlugin::getLogin() returns Hybridauth entries (arrays) and, for form plugins such as LoginSocialPlatforms, LoginLDAP
 * and LoginWordPress, include paths (strings). The provider lookup loops of objects/login.json.php and
 * plugin/MobileManager/oauth2.php must skip the strings: indexing a string with 'loginObject' is a fatal TypeError on
 * PHP 8, which broke Google/Facebook/Apple login whenever a form plugin sorted before the provider plugin.
 */
class LoginProviderListFormEntryTest extends TestCase
{
    private static function providerLoop($file)
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
        $start = strpos($source, 'foreach ($login as $value) {');
        if ($start === false) {
            throw new \RuntimeException("provider loop not found in {$file}");
        }
        $depth = 0;
        for ($i = strpos($source, '{', $start), $n = strlen($source); $i < $n; $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}' && --$depth === 0) {
                return substr($source, $start, $i - $start + 1);
            }
        }
        throw new \RuntimeException("unbalanced provider loop in {$file}");
    }

    public static function files()
    {
        return [['objects/login.json.php'], ['plugin/MobileManager/oauth2.php']];
    }

    /** @dataProvider files */
    public function testFormEntriesAreSkipped($file)
    {
        $plugin = new class {
            public function getDataObject()
            {
                return (object) ['id' => 'client-id', 'key' => 'client-secret'];
            }
        };
        $login = [
            '/var/www/plugin/LoginSocialPlatforms/view/loginButtons.php',
            ['parameters' => (object) ['type' => 'Facebook'], 'loginObject' => $plugin],
            '/var/www/plugin/LoginLDAP/view/login.php',
            ['parameters' => (object) ['type' => 'Google'], 'loginObject' => $plugin],
        ];
        $run = function ($login, $type) use ($file) {
            $_GET['type'] = $type;
            $id = $key = null;
            eval(self::providerLoop($file));
            return [$id, $key];
        };
        $saved = $_GET;
        try {
            $this->assertSame(['client-id', 'client-secret'], $run($login, 'Google'));
            $this->assertSame(['client-id', 'client-secret'], $run($login, 'Facebook'));
            $this->assertSame([null, null], $run(['/only/a/form.php'], 'Google'));
        } finally {
            $_GET = $saved;
        }
    }
}
