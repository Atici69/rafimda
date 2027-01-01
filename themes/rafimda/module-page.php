<?php
/** Modüllerin kendi içeriğini (kaçışlanmış HTML) mağaza düzeninde gösterdiği sayfa. @var string $content @var string $heading @var array $breadcrumbs */
$this->extend('layout', ['title' => $title, 'description' => $description ?? '', 'canonical' => $canonical ?? '', 'noindex' => $noindex ?? false]);
?>
<div class="container module-page">
    <?= $this->insert('partials/crumbs', ['breadcrumbs' => $breadcrumbs ?? []]) ?>
    <h1><?= e($heading) ?></h1>
    <?= $content ?>
</div>
