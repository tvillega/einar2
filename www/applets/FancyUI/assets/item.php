<?php
$initials = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $item['title']), 0, 2));
$searchBlob = strtolower($item['title'] . ' ' . $item['slug'] . ' ' . $item['summary'] . ' ' . implode(' ', $item['tags']));
?>
<article
    class="card <?= $item['enabled'] ? '' : 'disabled-card' ?>"
    data-section="<?= h($item['section']) ?>"
    data-state="<?= $item['enabled'] ? 'enabled' : 'disabled' ?>"
    data-search="<?= h($searchBlob) ?>"
>
    <div class="card-head">
        <div class="icon-box"><?= h($initials) ?></div>
        <div class="title-wrap">
            <div class="ns-row">
                <span class="type-badge <?= $item['external'] ? 'external' : '' ?>">
                    <?= h($item['badge']) ?>
                </span>
            </div>
            <h3 class="applet-title">
                <?php if (!$item['enabled']): ?>
                    <span
                        class="title-disabled"
                        title="<?= h($item['lockReason']) ?>"
                    >
                        <?= h($item['title']) ?>
                    </span>
                <?php elseif ($item['payload'] !== null): ?>
                    <a
                        href="#"
                        class="title-link"
                        data-payload="<?= h($item['payload']) ?>"
                        onclick="callEinarDaemon(event, this.dataset.payload)"
                    >
                        <?= h($item['title']) ?>
                    </a>
                <?php else: ?>
                    <a
                        href="<?= h($item['href']) ?>"
                        class="title-link"
                        <?= $item['external'] ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
                    >
                        <?= h($item['title']) ?>
                    </a>
                <?php endif; ?>
            </h3>
            <div class="slug-line"><?= h($item['slug']) ?></div>
        </div>
        <p class="summary"><?= h($item['summary']) ?></p>
    </div>

    <div class="card-actions">
        <div class="tags-line">
            <?php foreach ($item['tags'] as $tag): ?>
                <span class="tag"><?= h($tag) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
</article>
