<?php
/**
 * Yeni dosyalar yüklendiği hâlde sunucunun PHP önbelleği eski kodu çalıştırıyorsa (canlıda 1 Ocak 2027 görüldü) önbelleği bir kez
 * yeniler. Yeni dosya olduğu için eski kodla çalışan güncelleme de bu dosyanın yeni hâlini okur. Tablo değiştirmez.
 */
declare(strict_types=1);

use Sp\Core\Database\Database;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema, Database $db) {
        try {
            \Sp\Core\Support\Opcache::refresh(dirname(__DIR__, 2));
        } catch (\Throwable) {
            // önbellek kapalı ya da yasaklıysa yapılacak bir şey yok
        }
    },
];
