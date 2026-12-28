<?php
declare(strict_types=1);

namespace Sp\Modules\Importer;

/** Satıcının kendi kaynağından gelen ürünleri işleyen modülün uyması gereken arayüz ("importer.vendor_handler"). */
interface VendorHandler
{
    /** Dosyadaki ürün sayısı sınırı aşıyorsa hata verir. */
    public function checkTotal(int $total): void;

    /**
     * @param array<string, mixed> $s kaynak @param array<string, mixed> $item ham ürün @param array<string, float> $rates kurlar
     * @return array{0: string, 1: int, 2: string, 3: string, 4: string} durum, ürün id, mesaj, ad, dış no
     */
    public function importItem(array $s, array $item, int $runId, array $rates): array;

    /** Dosyada artık olmayan ürünleri stoksuz yapar. @return array{0: int, 1: string} [ürün sayısı, not] */
    public function missing(array $s, array $run): array;
}
