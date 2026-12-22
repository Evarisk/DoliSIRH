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
 * \file    core/tpl/frontend/dolisirh_pwa_expensereport_actions_frontend.tpl.php
 * \ingroup dolisirh
 * \brief   Actions handler for the expense receipts page of the DoliSIRH PWA
 *
 * Rendered by view/frontend/pwa_expensereport.php, which has checked the access of the user (inherits its scope).
 */

/** @var Conf $conf */
/** @var DoliDB $db */
/** @var Translate $langs */
/** @var User $user */
/** @var string $action */

if (!in_array($action, ['pwa_expense_state', 'pwa_expense_upload', 'pwa_expense_save', 'pwa_expense_delete'], true)) {
	return;
}

$payload = $action == 'pwa_expense_upload' ? [] : (array) json_decode((string) file_get_contents('php://input'), true);

// Person and month shown on the page: every answer gives their state back
$shownUserId = $action == 'pwa_expense_upload' ? GETPOSTINT('user_id') : (int) ($payload['user_id'] ?? 0);
$shownMonth  = $action == 'pwa_expense_upload' ? GETPOST('month', 'alphanohtml') : (string) ($payload['month'] ?? '');
$shownUserId = $shownUserId ?: (int) $user->id;

/**
 * Answer in JSON, with the state of the report shown, and stop.
 *
 * @param string               $error    Translated error, empty on success
 * @param int                  $reportId Report shown
 * @param array<string, mixed> $data     Data added to the answer
 * @return never
 */
$answer = function (string $error, int $reportId = 0, array $data = []) use ($db, $conf, $langs, $user, $shownUserId, $shownMonth) {
	top_httphead('application/json');
	print json_encode(['success' => $error === '', 'error' => $error, 'state' => dolisirh_pwa_expense_get_state($db, $conf, $langs, $user, $shownUserId, $shownMonth, $reportId)] + $data);
	exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	$answer($langs->transnoentities('NotEnoughPermissions'));
}

if ($action == 'pwa_expense_state') {
	$answer('', (int) ($payload['report_id'] ?? 0));
}

// One photo per request: a weak network loses one photo, not all of them
if ($action == 'pwa_expense_upload') {
	$reportId = GETPOSTINT('report_id');
	if (empty($_FILES['userfile']) || is_array($_FILES['userfile']['name'])) {
		$answer($langs->transnoentities('ErrorPwaExpenseTooLarge'), $reportId);
	}

	if ($reportId > 0) {
		$report = dolisirh_pwa_expense_fetch_report($db, $conf, $user, $reportId, true);
		if ($report === null) {
			$answer($langs->transnoentities('ErrorPwaExpenseReportClosed'));
		}
	} else {
		// The report of the month shown, for the person shown, is created by its first photo
		if (!isset(dolisirh_pwa_expense_people($db, $user)[$shownUserId])) {
			$answer($langs->transnoentities('NotEnoughPermissions'));
		}
		[$year, $month] = dolisirh_pwa_expense_month($shownMonth);
		$report         = dolisirh_pwa_expense_create_report($db, $conf, $user, $shownUserId, $year, $month);
		if ($report === null) {
			$answer($langs->transnoentities('PwaExpenseBlocked'));
		}
	}

	$fileId = dolisirh_pwa_expense_add_photo($conf, $langs, $report, $_FILES['userfile']);
	if (!is_int($fileId)) {
		$answer($fileId, (int) $report->id);
	}

	$answer('', (int) $report->id, ['file_id' => $fileId]);
}

$fileId  = (int) ($payload['file_id'] ?? 0);
$receipt = dolisirh_pwa_expense_fetch_receipt($db, $conf, $user, $fileId);
if ($receipt === null) {
	$answer($langs->transnoentities('ErrorPwaExpenseReportClosed'), (int) ($payload['report_id'] ?? 0));
}
[$report, $ecmFile] = $receipt;
$line               = dolisirh_pwa_expense_find_line($report, $fileId);

// Amount of a receipt: the line of the report that goes with the photo
if ($action == 'pwa_expense_save') {
	$amount  = (float) price2num((string) ($payload['amount'] ?? ''), 'MT');
	$typeId  = (int) ($payload['type_id'] ?? 0);
	$dateStr = (string) ($payload['date'] ?? '');
	$comment = trim(dol_string_nohtmltag((string) ($payload['comment'] ?? ''), 0));

	if ($amount <= 0) {
		$answer($langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('PwaExpenseAmount')), (int) $report->id);
	}

	// The type already on the line stays accepted, even if it has left the choices since
	$typeIds = array_column(dolisirh_pwa_expense_types($db, $langs), 'id');
	if (!in_array($typeId, $typeIds, true) && (!$line || (int) $line->fk_c_type_fees !== $typeId)) {
		$answer($langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('Type')), (int) $report->id);
	}

	if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dateStr, $dateParts) || !checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])) {
		$answer($langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('Date')), (int) $report->id);
	}
	$date = dol_mktime(12, 0, 0, (int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1], 'tzserver');

	// As on the core card: a date out of the period is refused or only reported, according to the setup
	$isOutOfPeriod = $dateStr < dol_print_date($report->date_debut, '%Y-%m-%d', 'tzserver') || $dateStr > dol_print_date($report->date_fin, '%Y-%m-%d', 'tzserver');
	if ($isOutOfPeriod && getDolGlobalString('EXPENSEREPORT_BLOCK_LINE_CREATION_IF_NOT_BETWEEN_DATES')) {
		$answer($langs->transnoentities('PwaExpenseOutOfPeriod'), (int) $report->id);
	}

	if ($line) {
		// What was set on the core card (VAT, project, quantity) is kept
		$qty     = (float) $line->qty ?: 1;
		$vatRate = $line->vatrate . ($line->vat_src_code ? ' (' . $line->vat_src_code . ')' : '');
		$result  = $report->updateline($line->id, $typeId, (int) $line->fk_project, $vatRate, $comment, $qty, (float) price2num($amount / $qty, 'MU'), $date, $report->id, (int) $line->fk_c_exp_tax_cat, $fileId);
	} else {
		$result = $report->addline(1, $amount, $typeId, '0', $date, $comment, 0, 0, 0, $fileId);
	}
	if ($result <= 0) {
		$answer($langs->transnoentities($report->error ?: 'Error'), (int) $report->id);
	}

	$answer('', (int) $report->id, ['warning' => $isOutOfPeriod ? $langs->transnoentities('PwaExpenseOutOfPeriod') : '']);
}

// The photo goes with its line: a line without its receipt would be paid without proof
if ($action == 'pwa_expense_delete') {
	if ($line && $report->deleteLine($line->id, $user) <= 0) {
		$answer($langs->transnoentities($report->error ?: 'Error'), (int) $report->id);
	}

	$filePath = dolisirh_pwa_expense_dir($conf, $report) . '/' . $ecmFile->filename;
	$report->delThumbs($filePath);
	if (!dol_delete_file($filePath, 1, 0, 0, $report)) {
		$answer($langs->transnoentities('Error'), (int) $report->id);
	}

	$answer('', (int) $report->id);
}
