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
 * \file    view/frontend/pwa_expensereport.php
 * \ingroup dolisirh
 * \brief   Mobile PWA page of DoliSIRH to drop photos of receipts on the expense reports of the user
 */

// Load DoliSIRH environment
if (file_exists('../dolisirh.main.inc.php')) {
	require_once __DIR__ . '/../dolisirh.main.inc.php';
} elseif (file_exists('../../dolisirh.main.inc.php')) {
	require_once __DIR__ . '/../../dolisirh.main.inc.php';
} else {
	die('Include of dolisirh main fails');
}

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once __DIR__ . '/../../lib/dolisirh_pwa_expensereport.lib.php';

/** @var Conf $conf */
/** @var DoliDB $db */
/** @var HookManager $hookmanager */
/** @var Translate $langs */
/** @var User $user */

saturne_load_langs(['trips', 'users', 'dolisirh@dolisirh', 'saturne@saturne']);

$action = GETPOST('action', 'aZ09');

$hookmanager->initHooks(['dolisirhpwaexpensereport']);

// Security check
saturne_check_access(dolisirh_pwa_expense_allowed($user));

/*
 * Actions
 */

$parameters = [];
$reshook    = $hookmanager->executeHooks('doActions', $parameters, $user, $action);
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook)) {
	require_once __DIR__ . '/../../core/tpl/frontend/dolisirh_pwa_expensereport_actions_frontend.tpl.php';
}

/*
 * View
 */

// The manifest link comes from hookSetManifest, printed before the page head
$title = $langs->trans('TripsAndExpenses');

$conf->dol_hide_topmenu  = 1;
$conf->dol_hide_leftmenu = 1;

saturne_header(0, '', $title, '', '', 0, 0, [], [], '', 'template-pwa dolisirh-pwa-body');

$initialState = dolisirh_pwa_expense_get_state($db, $conf, $langs, $user, GETPOSTINT('user_id'), GETPOST('month', 'alphanohtml'), GETPOSTINT('id'));
$expenseTypes = dolisirh_pwa_expense_types($db, $langs);
$people       = dolisirh_pwa_expense_people($db, $user);
$form         = new Form($db);

$labels = [
	'networkError' => $langs->transnoentities('PwaNetworkError'),
	'error'        => $langs->transnoentities('Error'),
	'sending'      => $langs->transnoentities('PwaExpenseSending', '%s'),
	'added'        => $langs->transnoentities('PwaExpenseAdded'),
	'addedSeveral' => $langs->transnoentities('PwaExpenseAddedSeveral', '%s'),
	'saved'        => $langs->transnoentities('PwaExpenseSaved'),
	'deleted'      => $langs->transnoentities('PwaExpenseDeleted'),
	'toComplete'   => $langs->transnoentities('PwaExpenseToComplete'),
	'toCompleteNb' => $langs->transnoentities('PwaExpenseToCompleteNb', '%s'),
	'receipt'      => $langs->transnoentities('PwaExpenseReceipt'),
	'otherLines'   => $langs->transnoentities('PwaExpenseOtherLines', '%s'),
	'notAPhoto'    => $langs->transnoentities('ErrorPwaExpenseNotAPhoto'),
	'deleteTitle'  => $langs->transnoentities('PwaExpenseDeleteTitle'),
	'deleteText'   => $langs->transnoentities('PwaExpenseDeleteText'),
	'deleteOk'     => $langs->transnoentities('Delete'),
];

$pwaPage = 'expensereport';
require_once __DIR__ . '/../../core/tpl/frontend/dolisirh_pwa_header.tpl.php';
require_once __DIR__ . '/../../core/tpl/frontend/dolisirh_pwa_expensereport.tpl.php';
require_once __DIR__ . '/../../core/tpl/frontend/dolisirh_pwa_confirm.tpl.php';
?>

<?php // A comment holding "</script>" must not close the data element: "<\/" reads the same in JSON ?>
<script id="dolisirh-expense-initial-state" type="application/json"><?php echo str_replace('</', '<\/', (string) json_encode($initialState)); ?></script>
<script id="dolisirh-expense-labels" type="application/json"><?php echo str_replace('</', '<\/', (string) json_encode($labels)); ?></script>

<?php
require_once __DIR__ . '/../../core/tpl/frontend/dolisirh_pwa_bottom_nav.tpl.php';

llxFooter();
$db->close();
