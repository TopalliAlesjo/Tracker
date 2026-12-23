<?php

declare(strict_types=1);

namespace App\Support\Formatting;

use App\Models\User;
use Illuminate\Support\HtmlString;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\InlinesOnly\InlinesOnlyExtension;
use League\CommonMark\Extension\Mention\Mention;
use League\CommonMark\Extension\Mention\MentionExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\TaskList\TaskListExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\AbstractInline;

/**
 * Trasforma il testo scritto dagli utenti (descrizioni, note) in HTML sicuro.
 *
 * Riproduce il plugin di formattazione del vecchio tracker con il Markdown attivo:
 * stessa sintassi, a capo singoli mantenuti, «#123» e «~456» come link,
 * menzioni «@utente», HTML grezzo mostrato come testo salvo pochi tag semplici.
 * Le opzioni sono in config/tracker/formatting.php.
 */
final class TextFormatter
{
    private ?MarkdownConverter $multiline = null;

    private ?MarkdownConverter $singleLine = null;

    /** @var array<string, bool> */
    private array $knownUsers = [];

    /**
     * Testo su più righe (descrizione, nota).
     */
    public function toHtml(?string $text): HtmlString
    {
        $text = $this->normalize($text);

        if ($text === '') {
            return new HtmlString('');
        }

        if (! config('tracker.formatting.markdown')) {
            return new HtmlString(nl2br($this->plain($text, $this->tags(false)), false));
        }

        $this->multiline ??= $this->converter(false);

        return new HtmlString(trim($this->multiline->convert($text)->getContent()));
    }

    /**
     * Testo su una riga (es. riassunto): solo formattazione in linea, nessun paragrafo.
     */
    public function inline(?string $text): HtmlString
    {
        $text = trim(preg_replace('/\s+/u', ' ', $this->normalize($text)) ?? '');

        if ($text === '') {
            return new HtmlString('');
        }

        if (! config('tracker.formatting.markdown')) {
            return new HtmlString($this->plain($text, $this->tags(true)));
        }

        $this->singleLine ??= $this->converter(true);

        return new HtmlString(trim($this->singleLine->convert($text)->getContent()));
    }

    private function normalize(?string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", (string) $text);
    }

    /**
     * @param  list<string>  $tags
     */
    private function plain(string $text, array $tags): string
    {
        return AllowedHtmlRenderer::restoreTags(e($text, false), $tags);
    }

    /**
     * @return list<string>
     */
    private function tags(bool $singleLine): array
    {
        /** @var list<string> $tags */
        $tags = config($singleLine ? 'tracker.formatting.html_tags_single_line' : 'tracker.formatting.html_tags', []);

        return $tags;
    }

    private function converter(bool $singleLine): MarkdownConverter
    {
        $mentions = [];

        if (config('tracker.formatting.ticket_links')) {
            $mentions['ticket'] = ['prefix' => '#', 'pattern' => '[1-9]\d*', 'generator' => $this->linkTo('tracker.formatting.ticket_url')];
            $mentions['note'] = ['prefix' => '~', 'pattern' => '[1-9]\d*', 'generator' => $this->linkTo('tracker.formatting.note_url')];
        }

        if (config('tracker.formatting.mentions')) {
            $mentions['user'] = ['prefix' => '@', 'pattern' => '[\w\-.]*\w(?![\w@])', 'generator' => $this->mentionUser(...)];
        }

        $environment = new Environment([
            // L'HTML grezzo passa da AllowedHtmlRenderer; «escape» resta come rete di sicurezza.
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            // Come il vecchio tracker: un singolo a capo va a capo anche nel testo.
            'renderer' => ['soft_break' => "<br>\n"],
            'external_link' => [
                'internal_hosts' => array_filter([parse_url((string) config('app.url'), PHP_URL_HOST)]),
                'open_in_new_window' => false,
                'nofollow' => 'external',
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
            'mentions' => $mentions,
            'max_nesting_level' => 50,
        ]);

        $environment->addExtension($singleLine ? new InlinesOnlyExtension : new CommonMarkCoreExtension);
        $environment->addExtension(new StrikethroughExtension);
        $environment->addExtension(new ExternalLinkExtension);
        $environment->addExtension(new MentionExtension);

        if (config('tracker.formatting.urls')) {
            $environment->addExtension(new AutolinkExtension);
        }

        if (! $singleLine) {
            $environment->addExtension(new TableExtension);
            $environment->addExtension(new TaskListExtension);
        }

        $html = new AllowedHtmlRenderer($this->tags($singleLine));
        $environment->addRenderer(HtmlBlock::class, $html, 100);
        $environment->addRenderer(HtmlInline::class, $html, 100);
        $environment->addRenderer(UserMention::class, new UserMention, 100);
        $environment->addRenderer(Image::class, new InternalImageRenderer, 100);

        return new MarkdownConverter($environment);
    }

    /**
     * @return callable(Mention): ?AbstractInline
     */
    private function linkTo(string $configKey): callable
    {
        return static function (Mention $mention) use ($configKey): ?AbstractInline {
            $template = (string) config($configKey);

            if ($template === '') {
                return null;
            }

            $url = str_replace('{id}', $mention->getIdentifier(), $template);

            return new Link($url, $mention->getPrefix().$mention->getIdentifier());
        };
    }

    private function mentionUser(Mention $mention): ?AbstractInline
    {
        $username = $mention->getIdentifier();

        $this->knownUsers[$username] ??= User::query()->where('username', $username)->exists();

        return $this->knownUsers[$username] ? new UserMention($username) : null;
    }
}
