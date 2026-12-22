<?php
/* Copyright (C) 2026 EVARISK
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    core/tpl/frontend/dolisirh_pwa_bottom_nav.tpl.php
 * \ingroup dolisirh
 * \brief   Bottom navigation bar of the DoliSIRH PWA pages, as in the other PWA of the modules
 *
 * Expects: $langs, $user, $pwaPage ('timespent' or 'expensereport').
 */

/** @var Translate $langs */
/** @var User $user */
/** @var string $pwaPage */

require_once __DIR__ . '/../../../lib/dolisirh_pwa_nav.lib.php';

$navItems = dolisirh_pwa_nav_items($user, $langs, $pwaPage);
?>
<nav class="dolisirh-pwa-nav" aria-label="<?php echo dol_escape_htmltag($langs->trans('Menu')); ?>">
	<?php foreach ($navItems as $navSlug => $navItem) : ?>
		<?php // The clocking tabs keep the ids the script of the page marks the current tab with ?>
		<a href="<?php echo dol_escape_htmltag($navItem['url']); ?>"
			class="dolisirh-pwa-nav__item<?php echo $navItem['active'] ? ' is-active' : ''; ?>"
			<?php echo $navItem['mode'] ? 'id="pwa-mode-' . dol_escape_htmltag($navItem['mode']) . '" data-mode="' . dol_escape_htmltag($navItem['mode']) . '"' : ''; ?>
			<?php echo $navItem['active'] ? 'aria-current="page"' : ''; ?>
			<?php echo $navSlug === 'dolibarr' ? 'title="' . dol_escape_htmltag($langs->trans('BackToDolibarr')) . '"' : ''; ?>>
			<i class="<?php echo dol_escape_htmltag($navItem['icon']); ?>" aria-hidden="true"></i>
			<span><?php echo dol_escape_htmltag($navItem['label']); ?></span>
		</a>
	<?php endforeach; ?>
</nav>
