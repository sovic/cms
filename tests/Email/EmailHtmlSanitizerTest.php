<?php
/** @noinspection HtmlRequiredAltAttribute */
/** @noinspection CssUnknownTarget */
/** @noinspection CssReplaceWithShorthandSafely */
/** @noinspection CssInvalidPropertyValue */
/** @noinspection HtmlDeprecatedAttribute */
/** @noinspection HtmlUnknownTarget */

namespace Sovic\Cms\Tests\Email;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sovic\Cms\Email\EmailHtmlSanitizer;

final class EmailHtmlSanitizerTest extends TestCase
{
    #[DataProvider('provider')]
    public function testSanitize(string $input, string $expected): void
    {
        self::assertSame($expected, (new EmailHtmlSanitizer())->sanitize($input));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provider(): array
    {
        return [
            'empty' => [
                '   ',
                '',
            ],
            'keeps allowed elements' => [
                '<h1>Nadpis</h1><h6>Malý</h6><p>Text <i>kurzíva</i><br>řádek</p><ul><li>a</li></ul><ol><li>b</li></ol>',
                '<h1>Nadpis</h1><h6>Malý</h6><p>Text <i>kurzíva</i><br>řádek</p><ul><li>a</li></ul><ol><li>b</li></ol>',
            ],
            'keeps czech diacritics and nbsp' => [
                '<p>Příliš žluťoučký&nbsp;kůň</p>',
                '<p>Příliš žluťoučký&nbsp;kůň</p>',
            ],
            'unwraps disallowed elements' => [
                '<section><p><strong>Tučně</strong> <span style="color:red">červeně</span></p></section><table><tr><td>buňka</td></tr></table>',
                '<p><strong>Tučně</strong> červeně</p>buňka',
            ],
            'limits image width, keeps aspect ratio' => [
                '<p><img src="https://example.com/a.jpg" alt="" width="1920" height="1080"></p>',
                '<p><img src="https://example.com/a.jpg" alt="" width="600" height="338"></p>',
            ],
            'limits image width without height' => [
                '<p><img src="https://example.com/a.jpg" width="800"></p>',
                '<p><img src="https://example.com/a.jpg" width="600"></p>',
            ],
            'keeps smaller image size' => [
                '<p><img src="https://example.com/a.jpg" width="600" height="400"><img src="https://example.com/b.jpg" width="120"></p>',
                '<p><img src="https://example.com/a.jpg" width="600" height="400"><img src="https://example.com/b.jpg" width="120"></p>',
            ],
            'keeps div with style' => [
                '<div style="padding: 10px" id="box" onclick="alert(1)"><p>Text</p></div>',
                '<div style="padding: 10px"><p>Text</p></div>',
            ],
            'keeps safe style properties normalized' => [
                '<div style="PADDING:10px 20px;background-color: rgb(240, 240, 240) ; text-align:center;color:#333">a</div>',
                '<div style="padding: 10px 20px; background-color: rgb(240, 240, 240); text-align: center; color: #333">a</div>',
            ],
            'removes unsafe style properties and values' => [
                '<div style="position: fixed; top: 0; display: none; background: url(https://t.example/p.gif); background-color: url(x); color: expression(alert(1)); width: calc(100% - 1px); margin: 0 auto; font-family: \'Arial\', serif">a</div>',
                '<div style="margin: 0 auto">a</div>',
            ],
            'removes style without safe declarations' => [
                '<div style="background-image: url(https://t.example/p.gif)">a</div>',
                '<div>a</div>',
            ],
            'removes escaped and commented style values' => [
                '<div style="color: re\\64; padding: 1px/**/2px">a</div>',
                '<div>a</div>',
            ],
            'renames em to i' => [
                '<p><em>kurzíva</em></p>',
                '<p><i>kurzíva</i></p>',
            ],
            'renames b to strong' => [
                '<p><b class="x">tučně</b></p>',
                '<p><strong>tučně</strong></p>',
            ],
            'removes executable elements with content' => [
                '<p>A</p><script>alert(1)</script><style>p{}</style><iframe src="https://x"></iframe><svg><a href="#">x</a></svg>',
                '<p>A</p>',
            ],
            'removes comments' => [
                '<p>A<!-- comment --></p>',
                '<p>A</p>',
            ],
            'removes style, class and event attributes' => [
                '<p style="text-align: center" class="lead" onclick="alert(1)">A</p><h2 style="color:red">B</h2>',
                '<p>A</p><h2>B</h2>',
            ],
            'keeps cta link' => [
                '<p><a class="int_cta_link" href="https://example.com/a?b=1&amp;c=2" target="_blank" rel="noopener">Klikněte</a></p>',
                '<p><a class="int_cta_link" href="https://example.com/a?b=1&amp;c=2" target="_blank" rel="noopener">Klikněte</a></p>',
            ],
            'filters link classes and target' => [
                '<a class="foo ext_link" href="/a" target="_top" onmouseover="x()">A</a>',
                '<a class="ext_link" href="/a">A</a>',
            ],
            'keeps placeholders' => [
                '<p><a class="int_cta_link" href="{link}">Odkaz</a> {name}</p><img src="{image_url}" alt="">',
                '<p><a class="int_cta_link" href="{link}">Odkaz</a> {name}</p><img src="{image_url}" alt="">',
            ],
            'keeps mailto and tel' => [
                '<a href="mailto:info@example.com">e</a><a href="tel:+420123">t</a>',
                '<a href="mailto:info@example.com">e</a><a href="tel:+420123">t</a>',
            ],
            'removes unsafe urls' => [
                '<a href="javascript:alert(1)">A</a><a href=" jav&#x09;ascript:alert(1)">B</a><a href="data:text/html,x">C</a>',
                '<a>A</a><a>B</a><a>C</a>',
            ],
            'keeps image attributes' => [
                '<img src="https://example.com/a.jpg" alt="a" width="200" height="100px" style="float:left" onerror="x()">',
                '<img src="https://example.com/a.jpg" alt="a" width="200">',
            ],
            'removes image without safe src' => [
                '<p>A<img src="data:image/svg+xml;base64,AAA" alt="a"><img alt="b"></p>',
                '<p>A</p>',
            ],
        ];
    }
}
