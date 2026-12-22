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
 * \file    core/tpl/frontend/dolisirh_pwa_confirm.tpl.php
 * \ingroup dolisirh
 * \brief   Confirmation dialog of the DoliSIRH PWA pages: title, text and button set by window.dolisirh.pwa.confirm()
 */

/** @var Translate $langs */
?>
<dialog id="pwa-confirm" class="ts-confirm" aria-labelledby="pwa-confirm-title" aria-describedby="pwa-confirm-text">
	<div class="ts-confirm__box">
		<span class="ts-confirm__icon"><i class="fas fa-exclamation-triangle"></i></span>
		<h2 id="pwa-confirm-title" class="ts-confirm__title"></h2>
		<p id="pwa-confirm-text" class="ts-confirm__text"></p>
		<div class="ts-confirm__actions">
			<button type="button" id="pwa-confirm-cancel" class="ts-confirm__cancel"><?php echo $langs->trans('Cancel'); ?></button>
			<button type="button" id="pwa-confirm-ok" class="ts-confirm__ok"></button>
		</div>
	</div>
</dialog>
