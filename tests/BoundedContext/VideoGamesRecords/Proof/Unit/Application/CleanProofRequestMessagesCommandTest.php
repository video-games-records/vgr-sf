<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Proof\Unit\Application;

use App\BoundedContext\VideoGamesRecords\Proof\Application\Command\CleanProofRequestMessagesCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CleanProofRequestMessagesCommandTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function messages(): iterable
    {
        yield 'single paragraph' => ['<p>Need proof.</p>', 'Need proof.'];
        yield 'paragraphs become lines' => ["<p>Hello</p>\n<p>Thanks</p>", "Hello\nThanks"];
        yield 'br' => ['line 1<br />line 2<br>line 3', "line 1\nline 2\nline 3"];
        yield 'entities decoded' => ['<p>&eacute;t&eacute; l&#39;an &quot;dernier&quot; &amp; co&nbsp;!</p>', 'été l\'an "dernier" & co !'];
        yield 'bold stripped' => ['<p><strong>Fake</strong> score</p>', 'Fake score'];
        yield 'link keeps url' => ['<a href="http://example.org/a.jpg">photo</a>', 'photo (http://example.org/a.jpg)'];
        yield 'escaped quotes link' => ['<a href=\"http://example.org/a.jpg\">photo</a>', 'photo (http://example.org/a.jpg)'];
        yield 'link label is url' => ['<a href="http://example.org">http://example.org</a>', 'http://example.org'];
        yield 'label is url without scheme' => ['<a href="http://example.org/A.JPG">example.org/a.jpg</a>', 'http://example.org/A.JPG'];
        yield 'script removed' => ['<img src=x onerror="alert(1)">hello', 'hello'];
        yield 'plain text unchanged' => ["Plain text\nwith line", "Plain text\nwith line"];
    }

    #[DataProvider('messages')]
    public function testToPlainText(string $html, string $expected): void
    {
        $this->assertSame($expected, CleanProofRequestMessagesCommand::toPlainText($html));
    }
}
