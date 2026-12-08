<?php

namespace Tests\Unit;

use App\Support\YouTube;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Paket C7.6: YouTube::id() hanya menerima URL video dari host YouTube yang dikenal.
 */
class YouTubeTest extends TestCase
{
    private const ID = 'dQw4w9WgXcQ';

    public static function validUrls(): array
    {
        $id = self::ID;

        return [
            'watch' => ["https://www.youtube.com/watch?v={$id}"],
            'watch tanpa www' => ["https://youtube.com/watch?v={$id}"],
            'watch http' => ["http://www.youtube.com/watch?v={$id}"],
            'watch + list' => ["https://www.youtube.com/watch?v={$id}&list=PLabc123"],
            'watch v di tengah' => ["https://www.youtube.com/watch?feature=share&v={$id}&t=10s"],
            'youtu.be' => ["https://youtu.be/{$id}"],
            'youtu.be + si' => ["https://youtu.be/{$id}?si=abcDEF123"],
            'youtu.be + t' => ["https://youtu.be/{$id}?t=10s"],
            'embed' => ["https://www.youtube.com/embed/{$id}"],
            'embed + query' => ["https://www.youtube.com/embed/{$id}?start=5&rel=0"],
            'shorts' => ["https://www.youtube.com/shorts/{$id}"],
            'live' => ["https://www.youtube.com/live/{$id}?feature=share"],
            'v' => ["https://www.youtube.com/v/{$id}"],
            'mobile' => ["https://m.youtube.com/watch?v={$id}"],
            'nocookie embed' => ["https://www.youtube-nocookie.com/embed/{$id}"],
            'nocookie tanpa www' => ["https://youtube-nocookie.com/embed/{$id}?enablejsapi=1"],
            'host huruf besar' => ["https://WWW.YouTube.COM/watch?v={$id}"],
            'spasi di tepi' => ["  https://youtu.be/{$id}  "],
            'id berisi - dan _' => ['https://youtu.be/a-b_c-d_e-f'],
        ];
    }

    #[DataProvider('validUrls')]
    public function test_valid_urls_return_the_video_id(string $url): void
    {
        $expected = $url === 'https://youtu.be/a-b_c-d_e-f' ? 'a-b_c-d_e-f' : self::ID;

        $this->assertSame($expected, YouTube::id($url));
    }

    public static function invalidUrls(): array
    {
        return [
            'null' => [null],
            'kosong' => [''],
            'spasi saja' => ['   '],
            'bukan url' => ['bukan url'],
            'host lain' => ['https://vimeo.com/123456789'],
            'youtube di query host lain' => ['https://evil.com/?u=youtube.com/watch?v=AAAAAAAAAAA'],
            'subdomain tiruan' => ['https://youtube.com.evil.com/watch?v=AAAAAAAAAAA'],
            'awalan tiruan' => ['https://evilyoutube.com/watch?v=AAAAAAAAAAA'],
            'userinfo (trik @)' => ['https://youtube.com@evil.com/watch?v=AAAAAAAAAAA'],
            'userinfo + password' => ['https://user:pass@www.youtube.com/watch?v=AAAAAAAAAAA'],
            'id 10 karakter' => ['https://www.youtube.com/watch?v=AAAAAAAAAA'],
            'id 12 karakter' => ['https://www.youtube.com/watch?v=AAAAAAAAAAAA'],
            'id berisi karakter ilegal' => ['https://www.youtube.com/watch?v=AAAAA<AAAAA'],
            'youtu.be id 10' => ['https://youtu.be/AAAAAAAAAA'],
            'playlist' => ['https://www.youtube.com/playlist?list=PLabcdefghijk'],
            'channel' => ['https://www.youtube.com/channel/UCabcdefghijklmnopqrstuv'],
            'handle' => ['https://www.youtube.com/@namakanal'],
            'watch tanpa v' => ['https://www.youtube.com/watch'],
            'v bukan string' => ['https://www.youtube.com/watch?v[]=AAAAAAAAAAA'],
            'embed tanpa id' => ['https://www.youtube.com/embed/'],
            'path tak dikenal' => ['https://www.youtube.com/results/AAAAAAAAAAA'],
            'javascript' => ['javascript:alert(1)//youtube.com/watch?v=AAAAAAAAAAA'],
            'data' => ['data:text/html,<iframe src="https://youtu.be/AAAAAAAAAAA">'],
            'ftp' => ['ftp://www.youtube.com/watch?v=AAAAAAAAAAA'],
            'tanpa skema' => ['www.youtube.com/watch?v=AAAAAAAAAAA'],
            'protocol-relative' => ['//www.youtube.com/watch?v=AAAAAAAAAAA'],
            'port tiruan lewat userinfo' => ['https://www.youtube.com:443@evil.com/watch?v=AAAAAAAAAAA'],
        ];
    }

    #[DataProvider('invalidUrls')]
    public function test_invalid_urls_return_null(?string $url): void
    {
        $this->assertNull(YouTube::id($url));
    }

    public function test_canonical_url_drops_tracking_parameters(): void
    {
        $id = YouTube::id('https://youtu.be/'.self::ID.'?si=lacak&t=10s');

        $this->assertSame('https://www.youtube.com/watch?v='.self::ID, YouTube::canonicalUrl($id));
        $this->assertSame($id, YouTube::id(YouTube::canonicalUrl($id)), 'bentuk kanonik harus bisa dibaca kembali');
    }

    public function test_embed_url_uses_nocookie_host_and_encodes_origin(): void
    {
        $url = YouTube::embedUrl(self::ID, 'https://lms.contoh.test');

        $this->assertStringStartsWith('https://www.youtube-nocookie.com/embed/'.self::ID.'?', $url);
        $this->assertStringContainsString('enablejsapi=1', $url);
        $this->assertStringContainsString('rel=0', $url);
        $this->assertStringContainsString('playsinline=1', $url);
        $this->assertStringContainsString('origin=https%3A%2F%2Flms.contoh.test', $url);
    }
}
