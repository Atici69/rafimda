<?php
declare(strict_types=1);

namespace Sp\Tests;

final class VariantSwatchTest extends TestCase
{
    public function testColourSwatchesInitialInStockPickAndGreyedValues(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop']);
        $pid = $app->container->get('catalog')->save(['name' => 'Renkli Tişört', 'price' => 300, 'stock' => 0, 'track_stock' => 1, 'active' => 1,
            'options' => [['name' => 'Renk', 'values' => ['Siyah', 'Kırmızı', 'Fıstık Rengi']], ['name' => 'Beden', 'values' => ['S', 'M']]],
            'variants' => [
                ['options' => ['Renk' => 'Siyah', 'Beden' => 'S'], 'stock' => 0], ['options' => ['Renk' => 'Siyah', 'Beden' => 'M'], 'stock' => 0],
                ['options' => ['Renk' => 'Kırmızı', 'Beden' => 'S'], 'stock' => 3], ['options' => ['Renk' => 'Kırmızı', 'Beden' => 'M'], 'stock' => 0],
                ['options' => ['Renk' => 'Fıstık Rengi', 'Beden' => 'S'], 'stock' => 2], ['options' => ['Renk' => 'Fıstık Rengi', 'Beden' => 'M'], 'stock' => 0],
            ]]);
        $url = (string) parse_url(\Sp\Modules\Catalog\Catalog::productUrl($app->container->get('catalog')->find($pid)), PHP_URL_PATH);
        $page = $this->request('GET', $url);
        $this->assertSame(200, $page->status);
        $body = $page->body;
        // renk seçeneği renk dairesiyle; bilinmeyen renk adı yazıyla kalır
        $this->assertContains('opt-color', $body);
        $this->assertContains('background:#d32f2f', $body);
        $this->assertContains('<b class="sr-only">Kırmızı</b>', $body);
        $this->assertContains('<span>Fıstık Rengi</span>', $body);
        // hiç stoğu olmayan renk ve beden gri; ilk seçim stoktaki ilk varyant (Kırmızı / S)
        $this->assertTrue((bool) preg_match('/<label class="is-out" title="Siyah \(tükendi\)">/u', $body), 'stoksuz renk gri');
        $this->assertTrue((bool) preg_match('/<label class="is-out" title="M \(tükendi\)">/u', $body), 'stoksuz beden gri');
        $this->assertTrue((bool) preg_match('/value="Kırmızı" checked/u', $body), 'stoktaki renk seçili');
        $this->assertTrue((bool) preg_match('/value="S" checked/u', $body), 'stoktaki beden seçili');
        $this->assertFalse((bool) preg_match('/value="Siyah" checked/u', $body));
        $this->assertSame('#111111', \Sp\Modules\Catalog\Catalog::colorHex(' SİYAH '), 'büyük harf ve boşluk');
    }
}
