<div class="wrap narrow">
  <?= render_page('partials/crumbs', ['items' => [[$page['title'], '']]], '') ?>
  <div class="card richtext">
    <h1><?= e($page['title']) ?></h1>
    <?= trim((string)$page['body']) !== '' ? render_text_block((string)$page['body']) : '<p class="muted">' . txe('page.empty') . '</p>' ?>
  </div>
</div>
