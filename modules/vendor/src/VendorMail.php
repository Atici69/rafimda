<?php
declare(strict_types=1);

namespace Sp\Modules\Vendor;

use Sp\Core\App;

/** Satıcı e-postaları: vendor::mail/{şablon}, mağaza e-postalarının ortak düzeniyle (shop::mail/layout). */
final class VendorMail
{
    public function __construct(private App $app)
    {
    }

    /** @param array<string, mixed> $data */
    public function send(string $to, string $subject, string $template, array $data = []): bool
    {
        if ($to === '') {
            return false;
        }
        try {
            $view = $this->app->view();
            $body = $view->render('vendor::mail/' . $template, $data + ['subject' => $subject]);
            $html = $view->render('shop::mail/layout', ['subject' => $subject, 'body' => $body]);
        } catch (\Throwable $e) {
            $this->app->logger()->log('error', 'Satıcı e-postası işlenemedi: ' . $e->getMessage(), ['template' => $template], 'mail');
            return false;
        }
        return $this->app->mailer()->send($to, $subject . ' | ' . setting('site.name', 'Rafımda'), $html, setting('site.email'));
    }
}
