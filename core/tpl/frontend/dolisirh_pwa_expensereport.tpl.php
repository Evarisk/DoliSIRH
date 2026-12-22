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
 * \file    core/tpl/frontend/dolisirh_pwa_expensereport.tpl.php
 * \ingroup dolisirh
 * \brief   Expense receipts screen of the DoliSIRH PWA: report of the month, its photos, and the sheet of one photo
 *
 * Rendered by view/frontend/pwa_expensereport.php (inherits its scope). Expects: $conf, $expenseTypes, $form, $initialState, $langs, $people.
 */

/** @var Conf $conf */
/** @var array<int, array{id:int, label:string}> $expenseTypes */
/** @var Form $form */
/** @var array<string, mixed> $initialState */
/** @var Translate $langs */
/** @var array<int, string> $people */
?>
<main class="dolisirh-pwa-main ts-card ts-expense" id="dolisirh-pwa-expense" data-ajax-url="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>">
	<input type="hidden" name="token" id="dolisirh-pwa-token" value="<?php echo newToken(); ?>">

	<?php
	// "Install the application" banner, as on the clocking page: the only page of the app for some employees
	$saturnePwaInstallTpl = dol_buildpath('/saturne/core/tpl/frontend/saturne_pwa_install.tpl.php');
	if (file_exists($saturnePwaInstallTpl)) {
		require_once $saturnePwaInstallTpl;
	}
	?>

	<!-- Status Toast Message -->
	<div id="pwa-status-msg" class="ts-msg" role="status" hidden></div>

	<?php if (count($people) > 1) : ?>
		<!-- Whose expense reports: only with subordinates, or the right on the expense reports of everybody. The user picker of Dolibarr, with the photos -->
		<div class="ts-expense-person" id="expense-person">
			<label for="expense-user-select"><?php echo $langs->trans('PwaExpensePerson'); ?></label>
			<?php echo dolisirh_pwa_expense_people_select($form, $people, (int) $initialState['user_id']); ?>
		</div>
	<?php endif; ?>

	<!-- Month shown, back to the past ones -->
	<div class="ts-cal-header ts-expense-month">
		<button type="button" id="expense-month-prev" class="ts-btn-icon" title="<?php echo dol_escape_htmltag($langs->trans('Previous')); ?>">&lsaquo;</button>
		<div class="ts-cal-title-wrap">
			<span id="expense-month-label" class="ts-cal-month-label"></span>
		</div>
		<button type="button" id="expense-month-next" class="ts-btn-icon" title="<?php echo dol_escape_htmltag($langs->trans('Next')); ?>">&rsaquo;</button>
	</div>

	<!-- Report that takes the photos: the one of the month, another one of the month can be chosen -->
	<div class="ts-expense-report" id="expense-report">
		<div class="ts-expense-report__name">
			<label for="expense-report-select"><?php echo $langs->trans('PwaExpenseReportOf'); ?></label>
			<span id="expense-report-label" class="ts-expense-report__label"></span>
			<select id="expense-report-select" class="ts-expense-report__select" hidden></select>
		</div>
		<strong id="expense-report-total" class="ts-expense-report__total"></strong>
		<a id="expense-report-link" class="ts-btn-icon" target="_blank" title="<?php echo dol_escape_htmltag($langs->trans('PwaExpenseOpenCard')); ?>" hidden><i class="fas fa-external-link-alt"></i></a>
	</div>

	<div id="expense-refused" class="wpeo-notice notice-warning" hidden>
		<div class="notice-content"><div class="notice-title"><?php echo $langs->trans('PwaExpenseRefused'); ?></div></div>
	</div>
	<div id="expense-sent" class="wpeo-notice notice-info" hidden>
		<div class="notice-content"><div class="notice-title"><?php echo $langs->trans('PwaExpenseSent'); ?></div></div>
	</div>

	<!-- Photos of the report -->
	<div id="expense-missing" class="ts-expense-missing" hidden></div>
	<ul id="expense-list" class="ts-expense-list"></ul>
	<div id="expense-other-lines" class="ts-expense-other" hidden></div>
	<div id="expense-empty" class="ts-expense-empty" hidden>
		<i class="fas fa-receipt" aria-hidden="true"></i>
		<span class="ts-expense-empty__title"><?php echo $langs->trans('PwaExpenseEmptyTitle'); ?></span>
		<span><?php echo $langs->trans('PwaExpenseEmptyText'); ?></span>
		<span class="ts-expense-empty__drop"><?php echo $langs->trans('PwaExpenseDropHint'); ?></span>
	</div>

	<!-- Always under the thumb: the camera, and the photos already taken -->
	<div class="ts-expense-bar" id="expense-bar">
		<button type="button" id="expense-btn-camera" class="ts-btn-clock">
			<i class="fas fa-camera"></i>
			<span id="expense-btn-camera-label"><?php echo $langs->trans('PwaExpenseTakePhoto'); ?></span>
		</button>
		<button type="button" id="expense-btn-gallery" class="ts-expense-bar__gallery" title="<?php echo dol_escape_htmltag($langs->trans('PwaExpensePickPhotos')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('PwaExpensePickPhotos')); ?>">
			<i class="fas fa-images"></i>
		</button>
		<input type="file" id="expense-input-camera" accept="image/*" capture="environment" hidden>
		<input type="file" id="expense-input-gallery" accept="image/*" multiple hidden>
	</div>
</main>

<!-- Sheet of one photo: its amount, or later -->
<dialog id="expense-sheet" class="ts-sheet" aria-labelledby="expense-sheet-title">
	<form id="expense-form" class="ts-sheet__box" novalidate>
		<div class="ts-sheet__head">
			<h2 id="expense-sheet-title" class="ts-sheet__title"><?php echo $langs->trans('PwaExpenseReceipt'); ?></h2>
			<button type="button" id="expense-btn-delete" class="ts-sheet__icon is-danger" aria-label="<?php echo dol_escape_htmltag($langs->trans('Delete')); ?>"><i class="fas fa-trash"></i></button>
			<button type="button" id="expense-btn-close" class="ts-sheet__icon" aria-label="<?php echo dol_escape_htmltag($langs->trans('CloseWindowShort')); ?>"><i class="fas fa-times"></i></button>
		</div>

		<a id="expense-photo-link" class="ts-sheet__photo" target="_blank"><img id="expense-photo" alt=""></a>

		<div class="ts-sheet__fields">
			<div class="ts-sheet__row">
				<div class="ts-sheet__field">
					<label for="expense-amount"><?php echo $langs->trans('PwaExpenseAmount'); ?></label>
					<div class="ts-sheet__amount">
						<input type="text" id="expense-amount" class="noborderfocus" inputmode="decimal" autocomplete="off" placeholder="0,00">
						<span><?php echo dol_escape_htmltag($langs->getCurrencySymbol($conf->currency)); ?></span>
					</div>
				</div>
				<div class="ts-sheet__field">
					<label for="expense-date"><?php echo $langs->trans('Date'); ?></label>
					<input type="date" id="expense-date" class="noborderfocus">
				</div>
			</div>

			<div class="ts-sheet__field">
				<span class="ts-sheet__caption" id="expense-types-caption"><?php echo $langs->trans('Type'); ?></span>
				<div class="ts-sheet__types" id="expense-types" role="group" aria-labelledby="expense-types-caption">
					<?php foreach ($expenseTypes as $expenseType) : ?>
						<button type="button" class="ts-sheet__type" data-type-id="<?php echo (int) $expenseType['id']; ?>" aria-pressed="false"><?php echo dol_escape_htmltag($expenseType['label']); ?></button>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="ts-sheet__field">
				<label for="expense-comment"><?php echo $langs->trans('PwaComment'); ?> <span class="ts-optional">(<?php echo $langs->trans('PwaOptional'); ?>)</span></label>
				<input type="text" id="expense-comment" class="noborderfocus" autocomplete="off" placeholder="<?php echo dol_escape_htmltag($langs->trans('PwaExpenseCommentPlaceholder')); ?>">
			</div>

			<div id="expense-sheet-error" class="ts-sheet__error" role="alert" hidden></div>
		</div>

		<div class="ts-sheet__actions">
			<button type="button" id="expense-btn-later" class="ts-sheet__later"><?php echo $langs->trans('PwaExpenseLater'); ?></button>
			<button type="submit" id="expense-btn-save" class="ts-sheet__save"><?php echo $langs->trans('Save'); ?></button>
		</div>
	</form>
</dialog>
