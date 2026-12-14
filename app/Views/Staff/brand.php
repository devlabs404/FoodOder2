<a class="brand<?= !empty($headerBrand) ? ' mobile-brand' : '' ?>" href="<?= $orderingHeader ? './' : 'staff/' ?>" <?php if ($orderingHeader): ?>@click.prevent="staff ? openTableSelector() : navigate('menu')" :aria-label="t('พันวา House')"<?php else: ?>aria-label="พันวา House"<?php endif; ?>>
  <span class="brand-mark"><img src="assets/images/restaurant-logo.png?v=<?= assetVersion('assets/images/restaurant-logo.png') ?>" alt="พันวา House"></span>
</a>
