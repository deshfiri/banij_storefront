<?php

use App\Support\SafeHtml;

/*
 * The formatted profile: what a product description may keep beyond a policy
 * page — the same cases Banij's own SafeHtml is held to.
 */
describe('the formatted profile (product descriptions)', function () {
    it('keeps a table the editor made, cells and spans included, without its column widths', function () {
        $html = '<table style="min-width: 75px"><colgroup><col style="min-width: 25px"><col></colgroup><tbody>'
            .'<tr><th colspan="2" rowspan="1"><p>Spec</p></th></tr>'
            .'<tr><td colspan="1" rowspan="1"><p>Weight</p></td><td><p>2.8 kg</p></td></tr>'
            .'</tbody></table>';

        expect(SafeHtml::cleanFormatted($html))->toBe(
            '<table><tbody><tr><th colspan="2"><p>Spec</p></th></tr><tr><td><p>Weight</p></td><td><p>2.8 kg</p></td></tr></tbody></table>',
        );
    });

    it('keeps alignment and nothing else of a style', function () {
        expect(SafeHtml::cleanFormatted('<p style="text-align: center; color: red">Centred</p><h2 style="text-align:right">Right</h2><p style="text-align: left">Left</p><p style="background:url(x)">Plain</p>'))
            ->toBe('<p style="text-align: center">Centred</p><h2 style="text-align: right">Right</h2><p>Left</p><p>Plain</p>');
    });

    it('keeps strikethrough, sub- and superscript', function () {
        expect(SafeHtml::cleanFormatted('<p><s>old</s> <strike>was</strike> H<sub>2</sub>O m<sup>2</sup></p>'))
            ->toBe('<p><s>old</s> <s>was</s> H<sub>2</sub>O m<sup>2</sup></p>');
    });

    it('still drops scripts, handlers and unsafe links inside a table', function () {
        expect(SafeHtml::cleanFormatted('<table><tbody><tr><td onclick="x()" style="text-align: justify"><p>ok<script>alert(1)</script></p><a href="javascript:alert(1)">bad</a><iframe src="x"></iframe></td></tr></tbody></table>'))
            ->toBe('<table><tbody><tr><td style="text-align: justify"><p>ok</p>bad</td></tr></tbody></table>');
    });

    it('refuses an absurd span', function () {
        expect(SafeHtml::cleanFormatted('<table><tbody><tr><td colspan="999" rowspan="-1"><p>x</p></td></tr></tbody></table>'))
            ->toBe('<table><tbody><tr><td><p>x</p></td></tr></tbody></table>');
    });

    it('leaves the ordinary profile as it was: a table there is lines of words, a style is dropped', function () {
        expect(SafeHtml::cleanBlocks('<table><tbody><tr><td>a</td><td>b</td></tr></tbody></table><p style="text-align:center"><s>c</s></p>'))
            ->toBe('<p>a<br>b</p><p>c</p>');
    });
});
