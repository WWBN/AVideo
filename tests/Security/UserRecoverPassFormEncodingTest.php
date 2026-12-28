<?php

namespace Tests\UserRecoverPassFormEncoding;

use PHPUnit\Framework\TestCase;

class Page
{
    public function __construct($title = [])
    {
    }
}

function __($text)
{
    return $text;
}

function getInputPassword($id, $attributes = '', $placeholder = '')
{
}

/**
 * GHSA-qh44-pjjf-jx86: objects/userRecoverPass.php printed the user name and the recovery value without
 * encoding inside the value attributes of the recovery form. A name that is not in the database keeps the
 * request value, so a double quote ended the attribute.
 *
 * The real form block and the real User::getUser()/getRecoverPass() are executed; only the database lookup
 * and the page helpers are stubbed.
 */
class UserRecoverPassFormEncodingTest extends TestCase
{
    private static $form;
    private $savedRequest;

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__, 2);

        $userSource = file_get_contents($root . '/objects/user.php');
        $getters = '';
        foreach (['getUser', 'getRecoverPass'] as $name) {
            self::assertSame(1, preg_match('/    public function ' . $name . '\(\)\s*\{.*?\n    \}/s', $userSource, $matches));
            $getters .= $matches[0] . "\n";
        }
        eval('namespace ' . __NAMESPACE__ . '; class User {
            public static $rows = [];
            private $user;
            private $recoverPass;
            public function __construct($id, $user = "", $password = "") {
                $this->user = $user;
                $this->recoverPass = self::$rows[$user] ?? null;
            }
            ' . $getters . '
        }');

        // From the user lookup of the form branch up to the final print()/exit.
        $page = file_get_contents($root . '/objects/userRecoverPass.php');
        self::assertSame(1, preg_match('/\} else \{\s+_error_log\([^\n]*\n(.*<\/script>\s*)<\?php\s+\$_page->print\(\);/s', $page, $matches));
        self::$form = $matches[1];
    }

    protected function setUp(): void
    {
        $this->savedRequest = $_REQUEST;
        User::$rows = [];
    }

    protected function tearDown(): void
    {
        $_REQUEST = $this->savedRequest;
    }

    private function render($user, $recoverPass)
    {
        $_REQUEST = ['user' => $user, 'recoverpass' => $recoverPass];
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; ' . self::$form);
        } finally {
            $html = ob_get_clean();
        }
        return $html;
    }

    /**
     * Attributes of the named input as an HTML parser reads them (what the browser would submit).
     */
    private function inputAttributes($html, $name)
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $nodes = (new \DOMXPath($document))->query('//input[@name="' . $name . '"]');
        $this->assertSame(1, $nodes->length);
        $attributes = [];
        foreach ($nodes->item(0)->attributes as $attribute) {
            $attributes[$attribute->name] = $attribute->value;
        }
        return $attributes;
    }

    public function testDoubleQuoteInTheUserStaysInsideTheValueAttribute(): void
    {
        $user = 'someone" plain words';
        $html = $this->render($user, 'anything');

        $this->assertStringContainsString('value="someone&quot; plain words"', $html);
        $attributes = $this->inputAttributes($html, 'user');
        $this->assertSame($user, $attributes['value']);
        $this->assertSame(['name', 'class', 'type', 'value', 'readonly'], array_keys($attributes));
    }

    public function testDoubleQuoteInTheRecoveryValueStaysInsideTheValueAttribute(): void
    {
        $recoverPass = 'abc" plain words';
        User::$rows = ['john.doe' => $recoverPass];
        $attributes = $this->inputAttributes($this->render('john.doe', $recoverPass), 'recoverPassword');

        $this->assertSame($recoverPass, $attributes['value']);
        $this->assertSame(['name', 'class', 'type', 'value', 'readonly'], array_keys($attributes));
    }

    public function testResetLinkShowsTheNameAndTheReadonlyRecoveryValue(): void
    {
        User::$rows = ['john.doe@example.com' => 'abc123'];
        $html = $this->render('john.doe@example.com', 'abc123');

        $this->assertStringContainsString('<input name="user" class="form-control" type="text" value="john.doe@example.com" readonly>', $html);
        $this->assertStringContainsString('<input name="recoverPassword" class="form-control" type="text" value="abc123" readonly>', $html);
    }

    public function testWrongRecoveryValueIsNotPrefilled(): void
    {
        User::$rows = ['john.doe' => 'abc123'];
        $attributes = $this->inputAttributes($this->render('john.doe', 'other'), 'recoverPassword');

        $this->assertSame('', $attributes['value']);
        $this->assertArrayNotHasKey('readonly', $attributes);
    }

    public function testNameWithSpecialCharactersIsSubmittedUnchanged(): void
    {
        foreach (['Tom & Ann', 'a > b', 'Tom &amp; Ann', 'José'] as $user) {
            User::$rows = [$user => 'abc123'];
            $this->assertSame($user, $this->inputAttributes($this->render($user, 'abc123'), 'user')['value']);
        }
    }
}
