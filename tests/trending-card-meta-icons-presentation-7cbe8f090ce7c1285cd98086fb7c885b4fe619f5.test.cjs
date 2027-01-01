const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Trending category icon has aria-hidden set to true", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/trending.php"), 'utf8');
    assert.ok(source.includes("<i aria-hidden=\"true\" class=\"<?php echo $value['iconClass']; ?>\"></i>"));
});

test("Trending view count icon has aria-hidden set to true", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/trending.php"), 'utf8');
    assert.ok(source.includes("<i aria-hidden=\"true\" class=\"fa fa-eye\"></i>"));
});

test("Trending creation time icon has aria-hidden set to true", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/trending.php"), 'utf8');
    assert.ok(source.includes("<i aria-hidden=\"true\" class=\"far fa-clock\"></i>"));
});

test("Trending channel icon has aria-hidden set to true", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/trending.php"), 'utf8');
    assert.ok(source.includes("<i aria-hidden=\"true\" class=\"fa fa-user\"></i>"));
});

test("Trending edit icon has aria-hidden set to true beside the translated edit label", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/trending.php"), 'utf8');
    assert.ok(source.includes("<i aria-hidden=\"true\" class=\"fa fa-edit\"></i> <?php echo __(\"Edit Video\"); ?>"));
});
