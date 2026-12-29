const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Name the redirect dialog opener with a translated URL label.", () => {
    const source = readFileSync(resolve(__dirname, '..', "plugin/Live/myLiveControls.php"), 'utf8');
    assert.ok(source.includes("<button id=\"promptForUrlBtn\" type=\"button\" aria-haspopup=\"dialog\" aria-controls=\"urlModal\" aria-label=\"<?php echo htmlspecialchars(__('Redirect URL'), ENT_QUOTES, 'UTF-8'); ?>\""));
});

test("Provide the translated heading referenced by the redirect dialog.", () => {
    const source = readFileSync(resolve(__dirname, '..', "plugin/Live/myLiveControls.php"), 'utf8');
    assert.ok(source.includes("<div class=\"modal-body\" id=\"modalBody\">\n                <h4 class=\"modal-title\" id=\"urlModalLabel\"><?php echo htmlspecialchars(__('Redirect Viewers'), ENT_QUOTES, 'UTF-8'); ?></h4>"));
});

test("Associate the translated redirect URL label with its field.", () => {
    const source = readFileSync(resolve(__dirname, '..', "plugin/Live/myLiveControls.php"), 'utf8');
    assert.ok(source.includes("<label for=\"customUrl\"><?php echo htmlspecialchars(__('Redirect URL'), ENT_QUOTES, 'UTF-8'); ?></label>\n                    <input type=\"text\" class=\"form-control\" id=\"customUrl\""));
});

test("Associate the translated message label with its field.", () => {
    const source = readFileSync(resolve(__dirname, '..', "plugin/Live/myLiveControls.php"), 'utf8');
    assert.ok(source.includes("<label for=\"customMessage\"><?php echo htmlspecialchars(__('Message'), ENT_QUOTES, 'UTF-8'); ?></label>\n                    <textarea class=\"form-control\" id=\"customMessage\""));
});
