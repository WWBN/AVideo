<?php

use PHPUnit\Framework\TestCase;

class InfiniteScrollQueryGuardTest extends TestCase
{
    /** @dataProvider queryCases */
    public function testOnlyMalformedPaginationIsRejected($query, $blocked): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $this->assertSame(1, preg_match('/# Reject malformed infinite-scroll pagination[^\n]*\n\s*RewriteCond %\{QUERY_STRING\} "([^"\n]+)"\r?\n\s*RewriteRule \^ - \[E=AVIDEO_MALFORMED_SCROLL:1,F,L\]/', $source, $match));
        $this->assertSame($blocked ? 1 : 0, preg_match('~' . $match[1] . '~', $query), $query);
    }

    public function queryCases(): array
    {
        $cases = [
            ['', false], ['current=2', false], ['isInfiniteScroll=0', false],
            ['isInfiniteScroll=01&current=2', false], ['isInfiniteScroll=99999999999999', false],
            ['redirectUri=%2Fpage%3FisInfiniteScroll%3Dwrong', false],
            ['q=someisInfiniteScroll=wrong', false], ['isInfiniteScrollExtra=wrong', false],
            ['isinfinitescroll=wrong', false], ['isInfiniteScroll=1&x=wrong', false],
            ['isInfiniteScroll=1&isInfiniteScroll=2', false],
        ];
        foreach (['isInfiniteScroll', '%69sInfiniteScroll', 'is%49nfiniteScroll', 'isInfinite%53croll', '%69%73%49%6e%66%69%6e%69%74%65%53%63%72%6f%6c%6c'] as $name) {
            foreach (['1', '%31', '1%32%30', '%30%30'] as $value) {
                $cases[] = [$name . '=' . $value . '&current=2', false];
            }
            foreach (['', 'NaN', '1%C2%A4t=2', '1%26current=2', '+1', '%201', '1%0a', '-1', '1.2'] as $value) {
                $cases[] = ['current=2&' . $name . '=' . $value, true];
            }
            foreach (['', '[]', '[x]', '%5B%5D', '%5bkey%5d'] as $suffix) {
                $cases[] = [$name . $suffix . ($suffix === '' ? '&current=2' : '=1'), true];
            }
        }
        $cases[] = ['isInfiniteScroll=1&isInfiniteScroll=NaN', true];
        $cases[] = ['isInfiniteScroll=NaN&isInfiniteScroll=1', true];
        return $cases;
    }
}
