const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

test("Trending card markup places overflow in a separate style attribute", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/trending.php"), 'utf8');
    assert.ok(source.includes("<div class=\"col-lg-12 searchResult thumbsImage mb-2 <?php echo getCSSAnimationClassAndStyle('animate__fadeInUp', 'trending', 0.2); ?>\" style=\"overflow: hidden;\">"));
});

test("Trending title link declares a two-line clamp and retains its font size", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/trending.php"), 'utf8');
    assert.ok(source.includes("<a class=\"h6 galleryLink col-lg-12\" style=\"font-size: 1.5em; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden;\""));
});

test("Trending description declares a three-line clamp and retains its margins", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/trending.php"), 'utf8');
    assert.ok(source.includes("<h4 class=\"mainAreaDescription\" itemprop=\"description\" style=\"display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; overflow: hidden; margin: 5px 0;\">"));
});

test("Trending video title link declares a two-line clamp with hidden overflow", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/trending.php"), 'utf8');
    assert.ok(source.includes("<a class=\"h6 galleryLink col-lg-12\" style=\"font-size: 1.5em; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden;\" videos_id=\"<?php echo $value['id']; ?>\""));
});

test("Trending video description declares a three-line clamp with its existing margins", () => {
    const source = readFileSync(resolve(__dirname, '..', "view/trending.php"), 'utf8');
    assert.ok(source.includes("<h4 class=\"mainAreaDescription\" itemprop=\"description\" style=\"display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; overflow: hidden; margin: 5px 0;\"><?php echo $value['description']; ?></h4>"));
});
