<?php

namespace Tests\Feature;

use App\Support\FontPreload;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FontPreloadTest extends TestCase
{
    private function cssPath(): string
    {
        // Ten sam sposób liczenia folderu co Spatie\GoogleFonts\GoogleFonts::path()
        return trim(config('google-fonts.path'), '/').'/'.substr(md5(config('google-fonts.fonts.default')), 0, 10).'/fonts.css';
    }

    public function test_preloads_only_latin_and_latin_ext_once(): void
    {
        Storage::fake(config('google-fonts.disk'));
        Storage::disk(config('google-fonts.disk'))->put($this->cssPath(), <<<'CSS'
/* cyrillic */
@font-face {
  font-family: 'Inter';
  font-weight: 300;
  src: url(http://localhost/storage/fonts/x/cyrillic.woff2) format('woff2');
}
/* latin-ext */
@font-face {
  font-family: 'Inter';
  font-weight: 300;
  src: url(http://localhost/storage/fonts/x/latin-ext.woff2) format('woff2');
}
/* latin */
@font-face {
  font-family: 'Inter';
  font-weight: 300;
  src: url(http://localhost/storage/fonts/x/latin.woff2) format('woff2');
}
/* latin */
@font-face {
  font-family: 'Inter';
  font-weight: 700;
  src: url(http://localhost/storage/fonts/x/latin.woff2) format('woff2');
}
CSS);

        $html = (string) FontPreload::links();

        $this->assertSame(1, substr_count($html, 'storage/fonts/x/latin.woff2'));
        $this->assertSame(1, substr_count($html, 'storage/fonts/x/latin-ext.woff2'));
        $this->assertStringNotContainsString('cyrillic', $html);
        $this->assertSame(2, substr_count($html, '<link rel="preload"'));
        $this->assertStringContainsString('as="font" type="font/woff2" crossorigin', $html);
    }

    public function test_empty_when_fonts_not_fetched(): void
    {
        Storage::fake(config('google-fonts.disk'));

        $this->assertSame('', (string) FontPreload::links());
    }
}
