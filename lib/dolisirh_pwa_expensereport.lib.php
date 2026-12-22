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
 * \file    lib/dolisirh_pwa_expensereport.lib.php
 * \ingroup dolisirh
 * \brief   Library of helper functions for the expense receipts page of the DoliSIRH PWA
 *
 * A receipt is a photo in the documents of a core expense report. Its amount is a line of the report linked to the
 * file (fk_ecm_files), as when a file is attached to a line on the core card: a photo without line is still to complete.
 */

require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT . '/ecm/class/ecmfiles.class.php';
require_once DOL_DOCUMENT_ROOT . '/expensereport/class/expensereport.class.php';

/**
 * Whether the user may drop receipts on their own expense reports.
 *
 * @param  User $user User
 * @return bool
 */
function dolisirh_pwa_expense_allowed(User $user): bool
{
	return isModEnabled('expensereport') && empty($user->socid) && $user->hasRight('expensereport', 'lire') && $user->hasRight('expensereport', 'creer');
}

/**
 * People whose expense reports the user may complete, as on the core card: the user and their subordinates, or
 * everybody with the right to create the expense reports of everybody.
 *
 * @param  DoliDB            $db   Database handler
 * @param  User              $user User
 * @return array<int,string>       Names by user id, the user first
 */
function dolisirh_pwa_expense_people(DoliDB $db, User $user): array
{
	$everybody = getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('expensereport', 'writeall_advance');

	$sql  = 'SELECT rowid, firstname, lastname, login FROM ' . MAIN_DB_PREFIX . 'user';
	$sql .= ' WHERE statut = 1 AND entity IN (' . getEntity('user') . ') AND (fk_soc IS NULL OR fk_soc = 0)';
	if (!$everybody) {
		$sql .= ' AND rowid IN (' . implode(',', array_map('intval', $user->getAllChildIds(1))) . ')';
	}
	$sql .= ' ORDER BY lastname, firstname';

	$people = [(int) $user->id => dolGetFirstLastname((string) $user->firstname, (string) $user->lastname) ?: (string) $user->login];
	$resql  = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		if (!isset($people[(int) $obj->rowid])) {
			$people[(int) $obj->rowid] = dolGetFirstLastname((string) $obj->firstname, (string) $obj->lastname) ?: (string) $obj->login;
		}
	}

	return $people;
}

/**
 * User picker of Dolibarr, limited to the people of the user, with the photo on the person chosen as in the list.
 *
 * @param  Form              $form     Form helper
 * @param  array<int,string> $people   Names by user id
 * @param  int               $selected Id of the person chosen
 * @return string                      HTML of the picker
 */
function dolisirh_pwa_expense_people_select(Form $form, array $people, int $selected): string
{
	$html = $form->select_dolusers($selected, 'expense-user-select', 0, null, 0, array_keys($people), '', '', 0, 0, '', 0, '', 'centpercent');

	// select2 draws the person chosen from data-select-html, and only the list from data-html
	return (string) preg_replace('/ data-html="([^"]*)"/', ' data-html="$1" data-select-html="$1"', $html);
}

/**
 * Whether receipts may still go on a report: a draft, or a refused one to correct.
 *
 * @param  ExpenseReport $report Expense report
 * @return bool
 */
function dolisirh_pwa_expense_is_open(ExpenseReport $report): bool
{
	return in_array((int) $report->status, [ExpenseReport::STATUS_DRAFT, ExpenseReport::STATUS_REFUSED], true);
}

/**
 * Expense report of one of the people of the user: no other report can be read or completed.
 *
 * @param  DoliDB             $db       Database handler
 * @param  Conf               $conf     Configuration
 * @param  User               $user     User
 * @param  int                $reportId Id of the report
 * @param  bool               $open     Only a report still open to receipts
 * @return ExpenseReport|null
 */
function dolisirh_pwa_expense_fetch_report(DoliDB $db, Conf $conf, User $user, int $reportId, bool $open): ?ExpenseReport
{
	$report = new ExpenseReport($db);
	if ($reportId <= 0 || $report->fetch($reportId) <= 0 || (int) $report->entity !== (int) $conf->entity) {
		return null;
	}
	if (!isset(dolisirh_pwa_expense_people($db, $user)[(int) $report->fk_user_author]) || ($open && !dolisirh_pwa_expense_is_open($report))) {
		return null;
	}

	return $report;
}

/**
 * Month asked for: the current one when it is missing, malformed or still to come.
 *
 * @param  string             $month Month as YYYY-MM
 * @return array{0:int, 1:int}       Year and month
 */
function dolisirh_pwa_expense_month(string $month): array
{
	$today = dol_getdate(dol_now());
	if (preg_match('/^(\d{4})-(\d{2})$/', $month, $parts) && (int) $parts[1] >= 2000 && (int) $parts[2] >= 1 && (int) $parts[2] <= 12
		&& $month <= sprintf('%04d-%02d', $today['year'], $today['mon'])) {
		return [(int) $parts[1], (int) $parts[2]];
	}

	return [(int) $today['year'], (int) $today['mon']];
}

/**
 * Expense reports of a person over a month, whatever their status, in the order of their periods.
 *
 * @param  DoliDB          $db       Database handler
 * @param  Conf            $conf     Configuration
 * @param  int             $authorId Id of the person
 * @param  int             $year     Year
 * @param  int             $month    Month
 * @return ExpenseReport[]           Reports by id
 */
function dolisirh_pwa_expense_month_reports(DoliDB $db, Conf $conf, int $authorId, int $year, int $month): array
{
	$sql  = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'expensereport';
	$sql .= ' WHERE entity = ' . (int) $conf->entity . ' AND fk_user_author = ' . $authorId;
	$sql .= " AND date_fin >= '" . $db->idate(dol_get_first_day($year, $month)) . "' AND date_debut <= '" . $db->idate(dol_get_last_day($year, $month)) . "'";
	$sql .= ' ORDER BY date_debut, rowid';

	$reports = [];
	$resql   = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$report = new ExpenseReport($db);
		if ($report->fetch((int) $obj->rowid) > 0) {
			$reports[(int) $report->id] = $report;
		}
	}

	return $reports;
}

/**
 * Period of the report to create for a person over a month: the latest days of the month that no report of theirs
 * covers, among those already begun.
 *
 * @param  DoliDB          $db       Database handler
 * @param  Conf            $conf     Configuration
 * @param  int             $authorId Id of the person
 * @param  int             $year     Year
 * @param  int             $month    Month
 * @return array<int>|null           Start and end timestamps, null when nothing is left and the core refuses overlaps
 */
function dolisirh_pwa_expense_new_period(DoliDB $db, Conf $conf, int $authorId, int $year, int $month): ?array
{
	$start = dol_get_first_day($year, $month);
	$end   = dol_get_last_day($year, $month);

	if (getDolGlobalString('EXPENSEREPORT_ALLOW_OVERLAPPING_PERIODS')) {
		return [$start, $end];
	}

	// Days of the month between the reports
	$free   = [];
	$cursor = $start;
	foreach (dolisirh_pwa_expense_month_reports($db, $conf, $authorId, $year, $month) as $report) {
		if ((int) $report->date_debut > $cursor) {
			$free[] = [$cursor, dol_time_plus_duree((int) $report->date_debut, -1, 'd')];
		}
		$cursor = max($cursor, dol_time_plus_duree((int) $report->date_fin, 1, 'd'));
	}
	if ($cursor <= $end) {
		$free[] = [$cursor, $end];
	}

	$period = null;
	foreach ($free as $days) {
		if ($days[0] <= dol_now()) {
			$period = $days;
		}
	}

	return $period;
}

/**
 * Name of a period: the month when it is a whole one, its two days otherwise.
 *
 * @param  int       $start Start timestamp
 * @param  int       $end   End timestamp
 * @param  Translate $langs Translations
 * @return string
 */
function dolisirh_pwa_expense_period_label(int $start, int $end, Translate $langs): string
{
	$startDate = dol_getdate($start);
	$endDate   = dol_getdate($end);
	$lastDay   = (int) dol_print_date(dol_get_last_day($startDate['year'], $startDate['mon']), '%d');
	$sameMonth = $startDate['year'] === $endDate['year'] && $startDate['mon'] === $endDate['mon'];

	if ($sameMonth && $startDate['mday'] === 1 && $endDate['mday'] === $lastDay) {
		return dol_ucfirst(dol_print_date($start, '%B %Y', 'tzserver', $langs));
	}

	return $langs->transnoentities('PwaExpensePeriod', dol_print_date($start, '%d/%m', 'tzserver'), dol_print_date($end, '%d/%m/%Y', 'tzserver'));
}

/**
 * Create the draft report of a person for the days of a month that no report of theirs covers yet.
 *
 * @param  DoliDB             $db       Database handler
 * @param  Conf               $conf     Configuration
 * @param  User               $user     User who creates it
 * @param  int                $authorId Id of the person it is for
 * @param  int                $year     Year
 * @param  int                $month    Month
 * @return ExpenseReport|null           Null when no report can be created
 */
function dolisirh_pwa_expense_create_report(DoliDB $db, Conf $conf, User $user, int $authorId, int $year, int $month): ?ExpenseReport
{
	$period = dolisirh_pwa_expense_new_period($db, $conf, $authorId, $year, $month);
	$author = new User($db);
	if ($period === null || $author->fetch($authorId) <= 0) {
		return null;
	}

	$report                    = new ExpenseReport($db);
	$report->date_debut        = $period[0];
	$report->date_fin          = $period[1];
	$report->fk_user_author    = $authorId;
	$report->fk_user_validator = (int) ($author->fk_user_expense_validator ?: $author->fk_user);

	$reportId = $report->create($user);
	if ($reportId <= 0) {
		dol_syslog(__FUNCTION__ . ' ' . $report->error, LOG_ERR);
		return null;
	}

	$report->fetch($reportId);

	return $report;
}

/**
 * Types of fees offered for a receipt, meals and transport first. The mileage needs a vehicle and has no receipt.
 *
 * @param  DoliDB                                $db    Database handler
 * @param  Translate                             $langs Translations
 * @return array<int, array{id:int, label:string}>
 */
function dolisirh_pwa_expense_types(DoliDB $db, Translate $langs): array
{
	$sql  = 'SELECT id, code, label FROM ' . MAIN_DB_PREFIX . "c_type_fees WHERE active = 1 AND code <> 'EX_KME'";
	$sql .= " ORDER BY CASE code WHEN 'TF_LUNCH' THEN 0 WHEN 'TF_TRIP' THEN 1 WHEN 'TF_OTHER' THEN 3 ELSE 2 END, id";

	$types = [];
	$resql = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$types[] = ['id' => (int) $obj->id, 'label' => dolisirh_pwa_expense_type_label((string) $obj->code, (string) $obj->label, $langs)];
	}

	return $types;
}

/**
 * Label of a type of fees, as on the core card: the translation of its code, or else its label.
 *
 * @param  string    $code  Code
 * @param  string    $label Label of the dictionary
 * @param  Translate $langs Translations
 * @return string
 */
function dolisirh_pwa_expense_type_label(string $code, string $label, Translate $langs): string
{
	$translated = $langs->transnoentitiesnoconv($code);

	return $translated !== $code ? $translated : $label;
}

/**
 * Documents folder of an expense report.
 *
 * @param  Conf          $conf   Configuration
 * @param  ExpenseReport $report Expense report
 * @return string
 */
function dolisirh_pwa_expense_dir(Conf $conf, ExpenseReport $report): string
{
	$root = $conf->expensereport->multidir_output[(int) $report->entity] ?? $conf->expensereport->dir_output;

	return $root . '/' . dol_sanitizeFileName($report->ref);
}

/**
 * Receipts of an expense report, latest first, with the line that gives their amount when it is known.
 *
 * @param  DoliDB                           $db     Database handler
 * @param  Conf                             $conf   Configuration
 * @param  Translate                        $langs  Translations
 * @param  ExpenseReport                    $report Expense report
 * @return array<int, array<string, mixed>>
 */
function dolisirh_pwa_expense_receipts(DoliDB $db, Conf $conf, Translate $langs, ExpenseReport $report): array
{
	$sql  = 'SELECT e.rowid, e.filename, d.rowid as line_id, d.total_ttc, d.date as line_date, d.comments, d.fk_c_type_fees, t.code, t.label';
	$sql .= ' FROM ' . MAIN_DB_PREFIX . 'ecm_files as e';
	$sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'expensereport_det as d ON d.fk_ecm_files = e.rowid AND d.fk_expensereport = ' . (int) $report->id;
	$sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_type_fees as t ON t.id = d.fk_c_type_fees';
	$sql .= " WHERE e.src_object_type = 'expensereport' AND e.src_object_id = " . (int) $report->id . " AND e.gen_or_uploaded = 'uploaded'";
	$sql .= ' ORDER BY e.rowid DESC';

	$dir      = dolisirh_pwa_expense_dir($conf, $report);
	$viewUrl  = DOL_URL_ROOT . '/viewimage.php?modulepart=expensereport&entity=' . (int) $report->entity . '&file=' . urlencode(dol_sanitizeFileName($report->ref) . '/');
	$receipts = [];
	$resql    = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		// A file split over several lines on the core card shows once, with its first line
		if (isset($receipts[(int) $obj->rowid])) {
			continue;
		}

		$isImage = image_format_supported($obj->filename) >= 0;
		// The core makes no thumb of an image already smaller than one
		$thumb   = getImageFileNameForSize($obj->filename, '_small');
		$thumb   = dol_is_file($dir . '/' . $thumb) ? $thumb : $obj->filename;

		$receipts[(int) $obj->rowid] = [
			'id'      => (int) $obj->rowid,
			'line_id' => (int) $obj->line_id,
			'thumb'   => $isImage ? $viewUrl . urlencode($thumb) : '',
			'photo'   => $isImage ? $viewUrl . urlencode($obj->filename) : '',
			'amount'  => $obj->line_id ? (float) $obj->total_ttc : 0,
			'price'   => $obj->line_id ? price($obj->total_ttc, 0, $langs, 1, -1, 2, 'auto') : '',
			'date'    => $obj->line_date ? substr((string) $obj->line_date, 0, 10) : '',
			'day'     => $obj->line_date ? dol_print_date($db->jdate($obj->line_date), '%d/%m', 'tzserver') : '',
			'comment' => trim(dol_string_nohtmltag((string) $obj->comments, 0)),
			'type_id' => (int) $obj->fk_c_type_fees,
			'type'    => $obj->line_id ? dolisirh_pwa_expense_type_label((string) $obj->code, (string) $obj->label, $langs) : '',
		];
	}

	return array_values($receipts);
}

/**
 * Add a photo to the documents of an expense report, named, resized and indexed as the core does.
 *
 * @param  Conf          $conf   Configuration
 * @param  Translate     $langs  Translations
 * @param  ExpenseReport $report Expense report
 * @param  array         $file   Uploaded file ($_FILES entry)
 * @return int|string            Id of the file in the index, or the translated error
 */
function dolisirh_pwa_expense_add_photo(Conf $conf, Translate $langs, ExpenseReport $report, array $file)
{
	$extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
	$maxSize    = getDolGlobalInt('MAIN_UPLOAD_DOC') * 1024;

	if ((int) $file['error'] === UPLOAD_ERR_INI_SIZE || $maxSize <= 0 || (int) $file['size'] > $maxSize) {
		return $langs->transnoentities('ErrorPwaExpenseTooLarge');
	}

	// The content decides, not the name sent by the browser
	$imageInfo = is_uploaded_file($file['tmp_name']) ? @getimagesize($file['tmp_name']) : false;
	if (!$imageInfo || empty($extensions[$imageInfo[2]])) {
		return $langs->transnoentities('ErrorPwaExpenseNotAPhoto');
	}

	$dir = dolisirh_pwa_expense_dir($conf, $report);
	if (!dol_is_dir($dir) && dol_mkdir($dir) < 0) {
		return $langs->transnoentities('Error');
	}

	// The ref as prefix: the core renames these files with the report when it is validated
	$baseName = dol_sanitizeFileName($report->ref) . '-' . dol_print_date(dol_now(), '%Y%m%d-%H%M%S', 'tzuserrel');
	$fileName = $baseName . '.' . $extensions[$imageInfo[2]];
	for ($i = 2; dol_is_file($dir . '/' . $fileName); $i++) {
		$fileName = $baseName . '-' . $i . '.' . $extensions[$imageInfo[2]];
	}

	$moved = dol_move_uploaded_file($file['tmp_name'], $dir . '/' . $fileName, 0, 0, (int) $file['error'], 0, 'userfile', $dir);
	if (!is_numeric($moved) || $moved <= 0) {
		return $langs->transnoentities(is_string($moved) ? $moved : 'Error');
	}

	$report->addThumbs($dir . '/' . $fileName);

	$fileId = addFileIntoDatabaseIndex($dir, $fileName, dol_sanitizeFileName((string) $file['name']), 'uploaded', 0, $report);
	if ($fileId <= 0) {
		$report->delThumbs($dir . '/' . $fileName);
		dol_delete_file($dir . '/' . $fileName, 1);
		return $langs->transnoentities('Error');
	}

	return (int) $fileId;
}

/**
 * Receipt of an open report of one of the people of the user: no other file can be completed or deleted.
 *
 * @param  DoliDB                                       $db     Database handler
 * @param  Conf                                         $conf   Configuration
 * @param  User                                         $user   User
 * @param  int                                          $fileId Id of the file in the index
 * @return array{0:ExpenseReport, 1:EcmFiles}|null              Report and file
 */
function dolisirh_pwa_expense_fetch_receipt(DoliDB $db, Conf $conf, User $user, int $fileId): ?array
{
	$ecmFile = new EcmFiles($db);
	if ($fileId <= 0 || $ecmFile->fetch($fileId) <= 0 || $ecmFile->src_object_type !== 'expensereport' || $ecmFile->gen_or_uploaded !== 'uploaded') {
		return null;
	}

	$report = dolisirh_pwa_expense_fetch_report($db, $conf, $user, (int) $ecmFile->src_object_id, true);

	return $report ? [$report, $ecmFile] : null;
}

/**
 * Line of the report linked to a receipt.
 *
 * @param  ExpenseReport          $report Expense report, with its lines
 * @param  int                    $fileId Id of the file in the index
 * @return ExpenseReportLine|null
 */
function dolisirh_pwa_expense_find_line(ExpenseReport $report, int $fileId): ?ExpenseReportLine
{
	foreach ($report->lines as $line) {
		if ((int) $line->fk_ecm_files === $fileId) {
			return $line;
		}
	}

	return null;
}

/**
 * Build the complete state payload of the expense receipts page.
 *
 * A month shows the reports of the person over it, whatever their status: those sent are read only. The days of the
 * month that no report covers yet make one more choice, created by its first photo.
 *
 * @param  DoliDB               $db       Database handler
 * @param  Conf                 $conf     Configuration
 * @param  Translate            $langs    Translations
 * @param  User                 $user     User
 * @param  int                  $authorId Person whose reports are shown, 0 for the user
 * @param  string               $month    Month shown as YYYY-MM, empty for the one of the report asked for or the current one
 * @param  int                  $reportId Report shown, 0 for the one that takes the receipts of today
 * @return array<string, mixed>
 */
function dolisirh_pwa_expense_get_state(DoliDB $db, Conf $conf, Translate $langs, User $user, int $authorId = 0, string $month = '', int $reportId = 0): array
{
	$people = dolisirh_pwa_expense_people($db, $user);
	$asked  = dolisirh_pwa_expense_fetch_report($db, $conf, $user, $reportId, false);
	if ($asked) {
		$authorId = (int) $asked->fk_user_author;
		$month    = $month ?: dol_print_date($asked->date_debut, '%Y-%m', 'tzserver');
	}
	if (!isset($people[$authorId])) {
		$authorId = (int) $user->id;
	}

	[$year, $mon] = dolisirh_pwa_expense_month($month);
	$today        = dol_print_date(dol_now(), '%Y-%m-%d', 'tzuserrel');
	$monthStart   = dol_get_first_day($year, $mon);
	$reports      = dolisirh_pwa_expense_month_reports($db, $conf, $authorId, $year, $mon);
	$newPeriod    = dolisirh_pwa_expense_new_period($db, $conf, $authorId, $year, $mon);

	$choices = [];
	foreach ($reports as $id => $report) {
		$label     = dolisirh_pwa_expense_period_label((int) $report->date_debut, (int) $report->date_fin, $langs);
		$choices[] = [
			'id'    => $id,
			'label' => (int) $report->status === ExpenseReport::STATUS_DRAFT ? $label : $label . ' · ' . dol_string_nohtmltag($report->getLibStatut(1)),
			'open'  => dolisirh_pwa_expense_is_open($report),
			'start' => dol_print_date($report->date_debut, '%Y-%m-%d', 'tzserver'),
			'end'   => dol_print_date($report->date_fin, '%Y-%m-%d', 'tzserver'),
		];
	}
	if ($newPeriod !== null) {
		$choices[] = [
			'id'    => 0,
			'label' => dolisirh_pwa_expense_period_label($newPeriod[0], $newPeriod[1], $langs),
			'open'  => true,
			'start' => dol_print_date($newPeriod[0], '%Y-%m-%d', 'tzserver'),
			'end'   => dol_print_date($newPeriod[1], '%Y-%m-%d', 'tzserver'),
		];
	}
	usort($choices, function ($a, $b) {
		return strcmp($a['start'], $b['start']);
	});

	// Shown first: the report asked for, or else the open one that takes the receipts of today, the latest open report,
	// the one to create, the latest report
	$current = null;
	$rank    = 0;
	foreach ($choices as $choice) {
		if ($asked && $choice['id'] === (int) $asked->id) {
			$choiceRank = 5;
		} elseif ($choice['open'] && $choice['start'] <= $today && $choice['end'] >= $today) {
			$choiceRank = 4;
		} elseif ($choice['open'] && $choice['id'] > 0) {
			$choiceRank = 3;
		} else {
			$choiceRank = $choice['open'] ? 2 : 1;
		}
		// The later of two choices of the same rank
		if ($choiceRank >= $rank) {
			$current = $choice;
			$rank    = $choiceRank;
		}
	}

	$report     = $current && $current['id'] > 0 ? $reports[$current['id']] : null;
	$receipts   = $report ? dolisirh_pwa_expense_receipts($db, $conf, $langs, $report) : [];
	$otherLines = 0;
	$receiptIds = array_column($receipts, 'id');
	foreach ($report->lines ?? [] as $line) {
		if (!in_array((int) $line->fk_ecm_files, $receiptIds, true)) {
			$otherLines++;
		}
	}

	$nextMonth = dol_time_plus_duree($monthStart, 1, 'm');

	return [
		'today'        => $today,
		// A receipt of a past month is not of today
		'default_date' => $current ? min(max($today, $current['start']), $current['end']) : $today,
		'user_id'      => $authorId,
		'month'      => sprintf('%04d-%02d', $year, $mon),
		'month_label'  => dol_ucfirst(dol_print_date($monthStart, '%B %Y', 'tzserver', $langs)),
		'prev_month'   => dol_print_date(dol_time_plus_duree($monthStart, -1, 'm'), '%Y-%m', 'tzserver'),
		'next_month'   => $nextMonth <= dol_now() ? dol_print_date($nextMonth, '%Y-%m', 'tzserver') : '',
		'report_id'    => $current ? $current['id'] : 0,
		'choices'      => array_map(function ($choice) {
			return ['id' => $choice['id'], 'label' => $choice['label']];
		}, $choices),
		'blocked'      => !$current || !$current['open'],
		'readonly'     => $report && !dolisirh_pwa_expense_is_open($report),
		'refused'      => $report && (int) $report->status === ExpenseReport::STATUS_REFUSED,
		'card_url'     => $report ? DOL_URL_ROOT . '/expensereport/card.php?id=' . $report->id : '',
		'total'        => price($report ? $report->total_ttc : 0, 0, $langs, 1, -1, 2, 'auto'),
		'receipts'     => $receipts,
		'other_lines'  => $otherLines,
	];
}
