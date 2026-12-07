<?php

namespace App\Console\Commands;

use App\Models\HelpArticle;
use App\Models\Lesson;
use App\Support\RichText;
use Illuminate\Console\Command;
use Masterminds\HTML5;

/**
 * Paket C6: dry-run sanitasi HTML. Hanya MEMBACA; tidak mengubah data.
 *
 * Menampilkan lesson bertipe `text` dan artikel Help Center yang isinya akan berubah secara berarti setelah
 * lewat RichText::clean(): elemen dan atribut yang dibuang. Perbedaan kosmetik (spasi, `<br>` -> `<br />`,
 * komentar `<!--block-->`, atribut `data-trix-*`, `class` selain pada img) diabaikan.
 *
 * Jalankan di server dengan cron sekali-jalan bila tak ada SSH:  php artisan content:sanitize-dry-run --all > ~/sanitize.txt
 */
class HtmlSanitizeDryRun extends Command
{
    protected $signature = 'content:sanitize-dry-run
        {--examples=5 : Jumlah contoh yang dicetak}
        {--all : Cetak semua ID yang berubah, bukan hanya contoh}';

    protected $description = 'Dry-run: daftar lesson teks dan artikel Help Center yang berubah setelah disanitasi (tanpa menulis apa pun)';

    public function handle(): int
    {
        $changed = [];
        $total = 0;

        Lesson::where('type', 'text')->select(['id', 'title', 'content'])->chunkById(200, function ($lessons) use (&$changed, &$total) {
            foreach ($lessons as $lesson) {
                $total++;
                $this->inspect('lesson', $lesson->id, $lesson->title, (string) $lesson->content, $changed);
            }
        });

        HelpArticle::select(['id', 'title', 'content'])->chunkById(200, function ($articles) use (&$changed, &$total) {
            foreach ($articles as $article) {
                $total++;
                $this->inspect('artikel', $article->id, $article->title, (string) $article->content, $changed);
            }
        });

        $this->info("Diperiksa: {$total} item. Berubah berarti: ".count($changed).'.');

        $shown = $this->option('all') ? $changed : array_slice($changed, 0, (int) $this->option('examples'));
        foreach ($shown as $row) {
            $this->line(sprintf('- %s #%d "%s": %s', $row['kind'], $row['id'], mb_strimwidth($row['title'], 0, 60, '…'), $row['summary']));
        }

        return self::SUCCESS;
    }

    private function inspect(string $kind, int $id, ?string $title, string $content, array &$changed): void
    {
        $removed = $this->removedParts($content, RichText::clean($content));

        if ($removed !== []) {
            $changed[] = ['kind' => $kind, 'id' => $id, 'title' => (string) $title, 'summary' => implode('; ', $removed)];
        }
    }

    /** @return list<string> */
    private function removedParts(string $before, string $after): array
    {
        $a = $this->inventory($before);
        $b = $this->inventory($after);
        $removed = [];

        foreach ($a as $key => $count) {
            $left = $count - ($b[$key] ?? 0);
            if ($left > 0) {
                $removed[] = $key.($left > 1 ? " ×{$left}" : '');
            }
        }

        return $removed;
    }

    /** Hitungan elemen (`<tag>`) dan atribut (`tag@attr`) yang bermakna; hal kosmetik diabaikan. */
    private function inventory(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $dom = (new HTML5(['disable_html_ns' => true]))->loadHTML('<!DOCTYPE html><html><body>'.$html.'</body></html>');
        $counts = [];

        foreach ($dom->getElementsByTagName('*') as $el) {
            $tag = strtolower($el->nodeName);
            if (in_array($tag, ['html', 'body', 'head'], true)) {
                continue;
            }
            $counts["<{$tag}>"] = ($counts["<{$tag}>"] ?? 0) + 1;

            foreach ($el->attributes as $attr) {
                $name = strtolower($attr->nodeName);
                if (str_starts_with($name, 'data-trix') || ($name === 'class' && $tag !== 'img')) {
                    continue;
                }
                $counts["{$tag}@{$name}"] = ($counts["{$tag}@{$name}"] ?? 0) + 1;
            }
        }

        return $counts;
    }
}
