<?php
/* Copyright (C) 2021-2023 EVARISK <technique@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    lib/dolisirh_timesheet.lib.php
 * \ingroup dolisirh
 * \brief   Library files with common functions for TimeSheet.
 */

// Load Dolibarr libraries.
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

// Load Saturne libraries.
dol_include_once('/saturne/lib/object.lib.php');

// Load DoliSIRH libraries.
require_once __DIR__ . '/../class/timesheet.class.php';
require_once __DIR__ . '/dolisirh_function.lib.php';
require_once __DIR__ . '/dolisirh_timespent.lib.php';
require_once __DIR__ . '/dolisirh_timesheet_rights.lib.php';

/**
 * Prepare timesheet pages header.
 *
 * @param  TimeSheet $object TimeSheet.
 * @return array     $head   Array of tabs.
 * @throws Exception
 */
function timesheet_prepare_head(TimeSheet $object): array
{
    global $conf, $langs, $user;

    $moreParams['documentType']       = 'TimeSheetDocument';
    $moreParams['attendantTableMode'] = 'simple';

    $head = saturne_object_prepare_head($object, [], $moreParams, true);

    if ($user->hasRight('dolisirh', 'timesheet', 'read')) {
        $head[] = [
            dol_buildpath('/dolisirh/view/timesheet/timesheet_timespent.php', 1) . '?id=' . $object->id,
            $conf->browser->layout != 'phone' ? '<i class="fas fa-clock pictofixedwidth"></i>' . $langs->trans('ConsumedTime') : '<i class="fas fa-clock"></i>',
            // Dolibarr gives the tab this key as id: 'timespent' is the id of the time spent modal of the tab
            'timesheet_timespent',
        ];
    }

    return $head;
}

/**
 * Get the date from which a timesheet can be created: a few days before its end date.
 *
 * @param  int $dateEnd Timesheet end date.
 * @return int          Creation start date, at midnight.
 */
function timesheet_get_creation_start_date(int $dateEnd): int
{
    $dateEnd = dol_getdate($dateEnd);

    return dol_time_plus_duree(dol_mktime(0, 0, 0, $dateEnd['mon'], $dateEnd['mday'], $dateEnd['year']), -TimeSheet::CREATION_DAYS_BEFORE_DATE_END, 'd');
}

/**
 * Keep a user selectable as timesheet assignee even if not flagged as employee:
 * otherwise the select silently falls back on the first employee of the list.
 *
 * @param TimeSheet $object TimeSheet.
 * @param int       $userID User to keep selectable.
 */
function timesheet_keep_user_assign_selectable(TimeSheet $object, int $userID): void
{
    // Type is 'integer:User:user/class/user.class.php:1:Filter', the filter can contain ':'
    $type    = explode(':', $object->fields['fk_user_assign']['type'], 5);
    $type[4] = '(' . $type[4] . ') OR (t.rowid:=:' . $userID . ')';

    $object->fields['fk_user_assign']['type'] = implode(':', $type);
}

/**
 * Keep only the employees whose timesheets the user may read in the select of the timesheet assignee.
 *
 * @param TimeSheet $object TimeSheet.
 * @param User      $user   User.
 */
function timesheet_limit_user_assign_to_readable(TimeSheet $object, User $user): void
{
    $userIDs = timesheet_get_readable_user_ids($user);
    if ($userIDs !== null) {
        $object->fields['fk_user_assign']['type'] .= ' AND (t.rowid:in:' . (implode(',', $userIDs) ?: '0') . ')';
    }
}

/**
 * Quantity of a payroll item posted by the timesheet card: "1,5" or "1.5" as typed in the stepper.
 *
 * @return float|null Quantity, null when missing, not a number or negative.
 */
function timesheet_get_posted_line_qty(): ?float
{
    $qty = trim(GETPOST('qty', 'alpha'));
    if ($qty === '') {
        return null;
    }

    $qty = price2num($qty);

    return is_numeric($qty) && $qty >= 0 ? (float) $qty : null;
}

/**
 * CSS custom properties of the time spent colors of the module setup: exceeded, not exceeded or not clocked, perfect.
 *
 * The days band, the employee cards of the timesheets page and the PWA read them, so that they follow the setup as the
 * difference lines do. Each color comes with a light tint for a background, a dark shade for a text and the text color
 * readable on it.
 *
 * @return string Declarations for a style attribute: --dolisirh-exceeded, --dolisirh-exceeded-tint...
 */
function dolisirh_time_spent_color_vars(): string
{
    require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';

    // Default colors of the module setup, for a value left empty
    $colors = [
        'exceeded'     => ['DOLISIRH_EXCEEDED_TIME_SPENT_COLOR', [255, 0, 0]],
        'not-exceeded' => ['DOLISIRH_NOT_EXCEEDED_TIME_SPENT_COLOR', [255, 165, 0]],
        'perfect'      => ['DOLISIRH_PERFECT_TIME_SPENT_COLOR', [0, 128, 0]],
    ];

    $declarations = [];
    foreach ($colors as $name => [$constant, $defaultColor]) {
        $rgb = array_map(static function ($component): int {
            return max(0, min(255, (int) $component));
        }, array_slice(colorStringToArray(getDolGlobalString($constant), $defaultColor), 0, 3));

        $shade      = array_map(static function (int $component): int {
            return (int) round($component * 0.55);
        }, $rgb);
        $brightness = ($rgb[0] * 299 + $rgb[1] * 587 + $rgb[2] * 114) / 1000;

        $declarations[] = '--dolisirh-' . $name . ': rgb(' . implode(', ', $rgb) . ')';
        $declarations[] = '--dolisirh-' . $name . '-tint: rgba(' . implode(', ', $rgb) . ', 0.14)';
        $declarations[] = '--dolisirh-' . $name . '-text: rgb(' . implode(', ', $shade) . ')';
        $declarations[] = '--dolisirh-' . $name . '-contrast: ' . ($brightness >= 150 ? '#0f172a' : '#ffffff');
    }

    return implode('; ', $declarations) . ';';
}

/**
 * Render the horizontal strip of daily cards for a timesheet, with hover details of recorded time.
 *
 * @param  TimeSheet          $object         Timesheet object.
 * @param  int                $firstDayToShow First day of the period.
 * @param  int                $lastDayToShow  Last day of the period.
 * @param  Workinghours|array $workingHours   Working hours of the assigned user.
 * @param  bool               $isClockable    The days may be selected and clocked on the page (js/modules/timesheetClock.js).
 * @return string                             HTML output.
 */
function timesheet_render_daily_calendar(TimeSheet $object, int $firstDayToShow, int $lastDayToShow, $workingHours, bool $isClockable = false): string
{
    global $db, $langs;

    $userID = (int) $object->fk_user_assign;
    if ($userID <= 0 || $firstDayToShow <= 0 || $lastDayToShow < $firstDayToShow) {
        return '';
    }

    $presenceTaskIDs = get_hr_project_task_ids('work_time');
    $absenceTaskIDs  = get_hr_project_task_ids('no_work_time');
    $hasHrWorkTime   = !empty($presenceTaskIDs);

    $startCursor = dol_mktime(0, 0, 0, (int) date('m', $firstDayToShow), (int) date('d', $firstDayToShow), (int) date('Y', $firstDayToShow), 'tzserver');
    $endCursor   = dol_mktime(0, 0, 0, (int) date('m', $lastDayToShow), (int) date('d', $lastDayToShow), (int) date('Y', $lastDayToShow), 'tzserver');

    $dayStart = date('Y-m-d', $startCursor);
    $dayEnd   = date('Y-m-d', $endCursor);

    $daily = [];

    $sql  = 'SELECT et.rowid, et.fk_element, et.element_date, et.element_duration, et.note,';
    $sql .= ' pt.ref as task_ref, pt.label as task_label,';
    $sql .= ' p.ref as project_ref, p.title as project_title';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'element_time as et';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task as pt ON pt.rowid = et.fk_element';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet as p ON p.rowid = pt.fk_projet';
    $sql .= " WHERE et.elementtype = 'task'";
    $sql .= ' AND et.fk_user = ' . $userID;
    $sql .= " AND et.element_date >= '" . $db->escape($dayStart) . "'";
    $sql .= " AND et.element_date <= '" . $db->escape($dayEnd) . " 23:59:59'";
    $sql .= ' ORDER BY et.element_date ASC, et.rowid ASC';

    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $dayKey   = dol_substr((string) $obj->element_date, 0, 10);
            $taskID   = (int) $obj->fk_element;
            $duration = (int) $obj->element_duration;
            if ($duration <= 0) {
                continue;
            }

            if (!isset($daily[$dayKey])) {
                $daily[$dayKey] = [
                    'pres_sec'     => 0,
                    'abs_sec'      => 0,
                    'proj_sec'     => 0,
                    'hr_entries'   => [],
                    'proj_entries' => [],
                ];
            }

            $entry = [
                'task_ref'      => (string) $obj->task_ref,
                'task_label'    => (string) $obj->task_label,
                'project_ref'   => (string) $obj->project_ref,
                'project_title' => (string) $obj->project_title,
                'duration'      => $duration,
                'note'          => trim((string) $obj->note),
            ];

            if (in_array($taskID, $absenceTaskIDs, true)) {
                $daily[$dayKey]['abs_sec']      += $duration;
                $entry['badge']                  = 'A';
                $daily[$dayKey]['hr_entries'][]  = $entry;
            } elseif ($hasHrWorkTime && in_array($taskID, $presenceTaskIDs, true)) {
                $daily[$dayKey]['pres_sec']     += $duration;
                $entry['badge']                  = 'P';
                $daily[$dayKey]['hr_entries'][]  = $entry;
            } elseif (!$hasHrWorkTime) {
                $daily[$dayKey]['pres_sec']       += $duration;
                $daily[$dayKey]['proj_sec']       += $duration;
                $daily[$dayKey]['proj_entries'][]  = $entry;
            } else {
                $daily[$dayKey]['proj_sec']       += $duration;
                $daily[$dayKey]['proj_entries'][]  = $entry;
            }
        }
        $db->free($resql);
    }

    $today    = dol_mktime(0, 0, 0, (int) date('m'), (int) date('d'), (int) date('Y'), 'tzserver');
    $todayStr = date('Y-m-d', $today);

    // Without any working hours set, an employee works from Monday to Friday when the days are clocked for everyone
    $hasWorkingHours = false;
    foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $weekDay) {
        $hasWorkingHours = $hasWorkingHours || dolisirh_working_hours_of_day($workingHours, 'workinghours_' . $weekDay) > 0;
    }

    // The day states take the time spent colors of the module setup
    $out    = '<div class="ts-cal-strip" style="' . dol_escape_htmltag(dolisirh_time_spent_color_vars()) . '">';
    $cursor = $startCursor;

    for ($i = 0; $cursor <= $endCursor && $i < 62; $i++) {
        $dayKey          = date('Y-m-d', $cursor);
        $dayOfWeek       = (int) date('N', $cursor);
        $isWeekEnd       = $dayOfWeek >= 6;
        $gmtDay          = dol_mktime(0, 0, 0, (int) date('m', $cursor), (int) date('d', $cursor), (int) date('Y', $cursor), 'gmt');
        $isPublicHoliday = !$isWeekEnd && num_public_holiday($gmtDay, $gmtDay + 86400) > 0;

        // A public holiday keeps the working hours of its weekday, justified by the public holiday task, as on the timesheet document
        $expectedSec = ($isWeekEnd || ($isPublicHoliday && !dolisirh_is_public_holiday_expected())) ? 0 : dolisirh_working_hours_of_day($workingHours, 'workinghours_' . dol_strtolower(date('l', $cursor))) * 60;
        $presSec     = $daily[$dayKey]['pres_sec'] ?? 0;
        $absSec      = $daily[$dayKey]['abs_sec'] ?? 0;
        $projSec     = $daily[$dayKey]['proj_sec'] ?? 0;
        $totalDaySec = $presSec + $absSec;

        if ($isWeekEnd && $expectedSec === 0 && $totalDaySec === 0 && $projSec === 0) {
            $cursor = dolisirh_add_days($cursor, 1);
            continue;
        }

        // The state follows the sign of the difference: over takes the exceeded color, ko the not exceeded or not
        // clocked one. A day to come is judged once time is clocked on it.
        $diff       = $totalDaySec - $expectedSec;
        $stateClass = 'cal-day-grey';
        $statusText = '00:00';
        if (($expectedSec > 0 && $diff === 0) || ($expectedSec === 0 && $totalDaySec > 0 && !$isWeekEnd)) {
            $stateClass = 'cal-day-ok';
            $statusText = $langs->transnoentities('TimeSheetBalanced');
        } elseif ($diff > 0 && ($expectedSec > 0 || $isWeekEnd)) {
            // More than expected, time on a week-end day included
            $stateClass = 'cal-day-over';
            $statusText = '+' . convertSecondToTime($diff, 'allhourmin');
        } elseif ($diff < 0 && ($cursor <= $today || $totalDaySec > 0)) {
            $stateClass = 'cal-day-ko';
            $statusText = '-' . convertSecondToTime(-$diff, 'allhourmin');
        }

        $paText  = '-';
        $paClass = 'is-none';
        if ($presSec > 0 && $absSec > 0) {
            $paText  = 'P/A';
            $paClass = 'is-pa';
        } elseif ($presSec > 0) {
            $paText  = 'P';
            $paClass = 'is-p';
        } elseif ($absSec > 0) {
            $paText  = 'A';
            $paClass = 'is-a';
        }

        $dayName = dol_strtoupper(dol_substr(dol_print_date($cursor, '%a', 'tzserver', $langs), 0, 3));
        $ddStr   = date('d', $cursor);
        $mmStr   = date('m', $cursor);
        $yyyyStr = date('Y', $cursor);
        $durStr  = $stateClass === 'cal-day-grey'
            ? ($expectedSec > 0 ? convertSecondToTime($expectedSec, 'allhourmin') : '00:00')
            : ($totalDaySec > 0 ? convertSecondToTime($totalDaySec, 'allhourmin') : '00:00');

        $expectedFmt = $expectedSec > 0 ? convertSecondToTime($expectedSec, 'allhourmin') : '00:00';
        $loggedFmt   = $totalDaySec > 0 ? convertSecondToTime($totalDaySec, 'allhourmin') : '00:00';
        $presFmt     = $presSec > 0 ? convertSecondToTime($presSec, 'allhourmin') : '00:00';
        $absFmt      = $absSec > 0 ? convertSecondToTime($absSec, 'allhourmin') : '00:00';
        $projFmt     = $projSec > 0 ? convertSecondToTime($projSec, 'allhourmin') : '00:00';

        $backToPageUrl = $object->id > 0
            ? dol_buildpath('/dolisirh/view/timesheet/timesheet_card.php', 1) . '?id=' . (int) $object->id
            : dol_buildpath('/dolisirh/view/timesheet/timesheet_page.php', 1) . '?year=' . (int) $yyyyStr . '&month=' . (int) $mmStr;
        $dayUrl = dol_buildpath('/dolisirh/view/timespent_range.php', 1) . '?year=' . (int) $yyyyStr . '&month=' . (int) $mmStr . '&day=' . (int) $ddStr . '&search_user_id=' . $userID . '&view_mode=month&backtopage=' . urlencode($backToPageUrl);

        $isTodayClass = ($dayKey === $todayStr) ? ' is-today' : '';

        $clockData = '';
        if ($isClockable) {
            $clockData  = ' data-user-id="' . $userID . '" data-date="' . $dayKey . '" data-remaining="' . max(0, $expectedSec - $totalDaySec) . '"';
            $clockData .= ' data-label="' . dol_escape_htmltag(dol_strtolower($dayName) . ' ' . $ddStr . '/' . $mmStr) . '"';
            // Weekday worked by the employee, a public holiday included: its absence may be clocked for everyone
            $isWorkday  = $hasWorkingHours ? dolisirh_working_hours_of_day($workingHours, 'workinghours_' . dol_strtolower(date('l', $cursor))) > 0 : !$isWeekEnd;
            $clockData .= ' data-workday="' . ($isWorkday ? 1 : 0) . '" data-full="' . ($totalDaySec > 0 && $totalDaySec >= $expectedSec ? 1 : 0) . '"';
        }

        $out .= '<a class="ts-cal-day ' . $stateClass . $isTodayClass . ($isClockable ? ' is-clockable' : '') . '" href="' . dol_escape_htmltag($dayUrl) . '" target="_blank"' . $clockData . '>';
        if ($isClockable) {
            $out .= '<span class="ts-cal-check" title="' . dol_escape_htmltag($langs->transnoentities('TimeSheetClockTick')) . '"></span>';
        }
        $out .= '<div class="ts-cal-day-top">';
        $out .= '<span class="ts-cal-day-name">' . dol_escape_htmltag($dayName) . '</span>';
        $out .= '<span class="ts-cal-pa-badge ' . $paClass . '">' . dol_escape_htmltag($paText) . '</span>';
        $out .= '</div>';
        $out .= '<span class="ts-cal-day-num">' . dol_escape_htmltag($ddStr) . '</span>';
        $out .= '<span class="ts-cal-day-month">' . dol_escape_htmltag($mmStr . '/' . $yyyyStr) . '</span>';
        $out .= '<span class="ts-cal-day-dur">' . dol_escape_htmltag($durStr) . '</span>';

        // Structured hover tooltip showing recorded time (HR presence/absence + project tasks)
        $out .= '<div class="ts-cal-day-tooltip">';
        $out .= '<div class="ts-cal-tt-header">';
        $out .= '<span class="ts-cal-tt-date">' . dol_escape_htmltag($dayName . ' ' . $ddStr . '/' . $mmStr . '/' . $yyyyStr) . '</span>';
        $out .= '<span class="ts-cal-tt-status ' . $stateClass . '">' . dol_escape_htmltag($statusText) . '</span>';
        $out .= '</div>';

        $out .= '<div class="ts-cal-tt-summary">';
        $out .= '<span>' . dol_escape_htmltag($langs->transnoentities('TimeSheetExpected') . ' : ' . $expectedFmt) . '</span>';
        $out .= '<span>' . dol_escape_htmltag($langs->transnoentities('TimeSheetLogged') . ' : ' . $loggedFmt . ' (P: ' . $presFmt . ' | A: ' . $absFmt . ')') . '</span>';
        $out .= '</div>';

        $hrEntries   = $daily[$dayKey]['hr_entries'] ?? [];
        $projEntries = $daily[$dayKey]['proj_entries'] ?? [];

        if (!empty($hrEntries)) {
            $out .= '<div class="ts-cal-tt-section">';
            foreach ($hrEntries as $hrEntry) {
                $durEntry = convertSecondToTime($hrEntry['duration'], 'allhourmin');
                $desc     = $hrEntry['task_ref'] . ' - ' . $hrEntry['task_label'];
                if ($hrEntry['note'] !== '') {
                    $desc .= ' (' . $hrEntry['note'] . ')';
                }
                $out .= '<div class="ts-cal-tt-row">';
                $out .= '<span class="ts-cal-tt-left"><span class="ts-cal-pa-badge is-' . dol_strtolower($hrEntry['badge']) . '">' . dol_escape_htmltag($hrEntry['badge']) . '</span> ' . dol_escape_htmltag($desc) . '</span>';
                $out .= '<span class="ts-cal-tt-right">' . dol_escape_htmltag($durEntry) . '</span>';
                $out .= '</div>';
            }
            $out .= '</div>';
        }

        if ($hasHrWorkTime) {
            $projDiffClass = ($projSec === $presSec) ? 'is-ok' : 'is-ko';
            $out .= '<div class="ts-cal-tt-section">';
            $out .= '<div class="ts-cal-tt-sec-title">';
            $out .= '<span>' . dol_escape_htmltag($langs->transnoentities('Projects') . ' :') . '</span>';
            $out .= '<span class="ts-cal-tt-sec-total ' . $projDiffClass . '">' . dol_escape_htmltag($projFmt) . '</span>';
            $out .= '</div>';
            if (!empty($projEntries)) {
                foreach ($projEntries as $projEntry) {
                    $durEntry = convertSecondToTime($projEntry['duration'], 'allhourmin');
                    $desc     = $projEntry['task_ref'] . ' - ' . ($projEntry['note'] !== '' ? $projEntry['note'] : $projEntry['task_label']);
                    $out .= '<div class="ts-cal-tt-row">';
                    $out .= '<span class="ts-cal-tt-left">&bull; ' . dol_escape_htmltag($desc) . '</span>';
                    $out .= '<span class="ts-cal-tt-right">' . dol_escape_htmltag($durEntry) . '</span>';
                    $out .= '</div>';
                }
            } else {
                $out .= '<div class="ts-cal-tt-empty">-</div>';
            }
            $out .= '</div>';
        }

        $out .= '</div>';
        $out .= '</a>';

        $cursor = dolisirh_add_days($cursor, 1);
    }

    $out .= '</div>';

    return $out;
}

/**
 * Load the signatures of several timesheets in one query.
 *
 * A signatory marked absent counts as done, as for the lock of the timesheet (SaturneSignature::checkSignatoriesSignatures()).
 *
 * @param  int[] $timeSheetIDs IDs of the timesheets.
 * @return array<int, array{missing: int, last_date: int, signatories: array<int, array{name: string, role: string, state: string, date: int}>}> Signatures by timesheet ID.
 * @throws Exception
 */
function timesheet_get_signature_states(array $timeSheetIDs): array
{
    global $db;

    $timeSheetIDs = array_filter(array_map('intval', $timeSheetIDs));
    if (empty($timeSheetIDs)) {
        return [];
    }

    dol_include_once('/saturne/class/saturnesignature.class.php');

    $states = [];

    $sql  = 'SELECT s.fk_object, s.role, s.status, s.attendance, s.firstname, s.lastname, s.signature_date';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'saturne_object_signature AS s';
    $sql .= " WHERE s.object_type = 'timesheet' AND s.status > 0";
    $sql .= ' AND s.fk_object IN (' . implode(',', $timeSheetIDs) . ')';
    $sql .= ' ORDER BY s.fk_object ASC, s.rowid ASC';

    $resql = $db->query($sql);
    if (!$resql) {
        return [];
    }

    while ($obj = $db->fetch_object($resql)) {
        $timeSheetID = (int) $obj->fk_object;
        if (!isset($states[$timeSheetID])) {
            $states[$timeSheetID] = ['missing' => 0, 'last_date' => 0, 'signatories' => []];
        }

        $signatureDate = !empty($obj->signature_date) ? (int) $db->jdate($obj->signature_date) : 0;
        if ((int) $obj->status == SaturneSignature::STATUS_SIGNED) {
            $state = 'signed';
            $states[$timeSheetID]['last_date'] = max($states[$timeSheetID]['last_date'], $signatureDate);
        } elseif ((int) $obj->attendance == SaturneSignature::ATTENDANCE_ABSENT) {
            $state = 'absent';
        } else {
            $state = 'pending';
            $states[$timeSheetID]['missing']++;
        }

        $states[$timeSheetID]['signatories'][] = [
            'name'  => trim($obj->firstname . ' ' . $obj->lastname),
            'role'  => (string) $obj->role,
            'state' => $state,
            'date'  => $signatureDate,
        ];
    }
    $db->free($resql);

    return $states;
}

/**
 * Render the signature cell of an employee row on the timesheets page.
 *
 * Signed by all: a check. Validated and waiting for signatures: a person with the number of missing signatures.
 * No timesheet, no signatory or a draft timesheet: an empty cell.
 *
 * @param  TimeSheet $object         Timesheet of the employee for the month, id 0 when there is none.
 * @param  array     $signatureState Signatures of the timesheet, see timesheet_get_signature_states().
 * @return string                    HTML output.
 */
function timesheet_render_signature_cell(TimeSheet $object, array $signatureState): string
{
    global $langs;

    $signatories = $signatureState['signatories'] ?? [];
    $missing     = (int) ($signatureState['missing'] ?? 0);

    if ($object->id <= 0 || empty($signatories) || ($missing > 0 && $object->status == TimeSheet::STATUS_DRAFT)) {
        return '<div class="ts-emp-follow ts-emp-sign is-empty"></div>';
    }

    $isSigned = ($missing === 0);
    $url      = dol_buildpath('/saturne/view/saturne_attendants.php', 1) . '?module_name=DoliSIRH&object_type=timesheet&document_type=TimeSheetDocument&attendant_table_mode=simple&id=' . (int) $object->id;

    $out  = '<a class="ts-emp-follow ts-emp-sign ' . ($isSigned ? 'is-signed' : 'is-pending') . '" href="' . dol_escape_htmltag($url) . '">';
    if ($isSigned) {
        $out .= '<i class="fas fa-check"></i>';
    } else {
        $out .= '<i class="fas fa-user"></i>';
        $out .= '<span class="ts-emp-follow-badge">' . $missing . '</span>';
    }

    // Hover tooltip with the state of each signatory
    $out .= '<div class="ts-emp-follow-tooltip">';
    $out .= '<div class="ts-cal-tt-header">';
    $out .= '<span>' . dol_escape_htmltag($object->ref) . '</span>';
    if ($isSigned) {
        $statusText = $langs->transnoentities('TimeSheetSignedByAll');
        if ($signatureState['last_date'] > 0) {
            $statusText .= ' ' . $langs->transnoentities('TimeSheetOnDate', dol_print_date($signatureState['last_date'], '%d/%m', 'tzuserrel'));
        }
        $out .= '<span class="ts-cal-tt-status cal-day-ok">' . dol_escape_htmltag($statusText) . '</span>';
    } else {
        $out .= '<span class="ts-cal-tt-status cal-day-ko">' . dol_escape_htmltag($langs->transnoentities('TimeSheetSignaturesMissing', $missing)) . '</span>';
    }
    $out .= '</div>';

    foreach ($signatories as $signatory) {
        if ($signatory['state'] === 'signed') {
            $stateText = $langs->transnoentities('Signed') . ($signatory['date'] > 0 ? ' ' . $langs->transnoentities('TimeSheetOnDate', dol_print_date($signatory['date'], 'day', 'tzuserrel')) : '');
        } elseif ($signatory['state'] === 'absent') {
            $stateText = $langs->transnoentities('Absent');
        } else {
            $stateText = $langs->transnoentities('PendingSignature');
        }

        $out .= '<div class="ts-cal-tt-row">';
        $out .= '<span class="ts-cal-tt-left">' . dol_escape_htmltag($signatory['name'] . ' (' . $langs->transnoentities($signatory['role']) . ')') . '</span>';
        $out .= '<span class="ts-cal-tt-right ts-emp-follow-' . $signatory['state'] . '">' . dol_escape_htmltag($stateText) . '</span>';
        $out .= '</div>';
    }

    $out .= '</div>';
    $out .= '</a>';

    return $out;
}

/**
 * Render the "transmitted" cell of an employee row on the timesheets page: date the timesheet was made, empty without timesheet.
 *
 * A draft timesheet is not transmitted yet: the cell says so instead of giving the date. A locked or archived one, that
 * can no longer change, has a padlock.
 *
 * @param  TimeSheet $object     Timesheet of the employee for the month, id 0 when there is none, with its date_creation.
 * @param  string    $authorName Name of the user who made the timesheet.
 * @return string                HTML output.
 */
function timesheet_render_sent_cell(TimeSheet $object, string $authorName): string
{
    global $langs;

    $madeDate = (int) $object->date_creation;
    if ($object->id <= 0 || $madeDate <= 0) {
        return '<div class="ts-emp-follow ts-emp-sent is-empty"></div>';
    }

    $url      = dol_buildpath('/dolisirh/view/timesheet/timesheet_card.php', 1) . '?id=' . (int) $object->id;
    $isDraft  = ((int) $object->status === TimeSheet::STATUS_DRAFT);
    $isLocked = ((int) $object->status >= TimeSheet::STATUS_LOCKED);

    if ($isDraft) {
        $out  = '<a class="ts-emp-follow ts-emp-sent is-draft" href="' . dol_escape_htmltag($url) . '">';
        $out .= '<i class="fas fa-pencil-alt"></i>';
        $out .= '<span class="ts-emp-sent-date">' . dol_escape_htmltag($langs->transnoentities('Draft')) . '</span>';
    } else {
        $out  = '<a class="ts-emp-follow ts-emp-sent is-sent" href="' . dol_escape_htmltag($url) . '">';
        $out .= '<i class="fas fa-' . ($isLocked ? 'lock' : 'calendar-check') . '"></i>';
        $out .= '<span class="ts-emp-sent-date">' . dol_escape_htmltag($langs->transnoentities('TimeSheetOnDate', dol_print_date($madeDate, '%d/%m', 'tzuserrel'))) . '</span>';
    }

    $out .= '<div class="ts-emp-follow-tooltip">';
    $out .= '<div class="ts-cal-tt-header">';
    $out .= '<span>' . dol_escape_htmltag($object->ref) . '</span>';
    if ($isDraft) {
        $out .= '<span class="ts-cal-tt-status cal-day-ko">' . dol_escape_htmltag($langs->transnoentities('TimeSheetNotSentYet')) . '</span>';
    } else {
        $out .= '<span class="ts-cal-tt-status cal-day-ok">' . dol_escape_htmltag($langs->transnoentities('TimeSheetSentOn', dol_print_date($madeDate, '%d/%m', 'tzuserrel'))) . '</span>';
    }
    $out .= '</div>';
    if ($isLocked) {
        $out .= '<div class="ts-cal-tt-row">';
        $out .= '<span class="ts-cal-tt-left">' . dol_escape_htmltag($langs->transnoentities('Status')) . '</span>';
        $out .= '<span class="ts-cal-tt-right">' . dol_escape_htmltag($langs->transnoentities((int) $object->status === TimeSheet::STATUS_ARCHIVED ? 'Archived' : 'Locked')) . '</span>';
        $out .= '</div>';
    }
    $out .= '<div class="ts-cal-tt-row">';
    $out .= '<span class="ts-cal-tt-left">' . dol_escape_htmltag($langs->transnoentities('DateCreation')) . '</span>';
    $out .= '<span class="ts-cal-tt-right">' . dol_escape_htmltag(dol_print_date($madeDate, 'dayhour', 'tzuserrel')) . '</span>';
    $out .= '</div>';
    if ($authorName !== '') {
        $out .= '<div class="ts-cal-tt-row">';
        $out .= '<span class="ts-cal-tt-left">' . dol_escape_htmltag($langs->transnoentities('Author')) . '</span>';
        $out .= '<span class="ts-cal-tt-right">' . dol_escape_htmltag($authorName) . '</span>';
        $out .= '</div>';
    }
    $out .= '</div>';
    $out .= '</a>';

    return $out;
}

/**
 * Render the "transmitted" cell of an employee without timesheet for the month: a button to make it.
 *
 * The button opens the creation form filled with the employee, the month and the label. Once saved, the form opens the new
 * timesheet, to fill and sign it; on cancel, it comes back to the timesheets page. Shown to the users who can create
 * timesheets. Greyed out until the timesheet of the month can be made, when the end date is checked
 * (DOLISIRH_TIMESHEET_CHECK_DATE_END).
 *
 * @param  User   $employee Employee of the row.
 * @param  int    $year     Year shown by the page.
 * @param  int    $month    Month shown by the page.
 * @return string           HTML output.
 */
function timesheet_render_create_cell(User $employee, int $year, int $month): string
{
    global $langs, $user;

    // An external user cannot be assigned to a timesheet (filter of the field fk_user_assign)
    if (!$user->hasRight('dolisirh', 'timesheet', 'write') || !empty($employee->socid)) {
        return '<div class="ts-emp-follow ts-emp-sent is-empty"></div>';
    }

    $firstDay   = dol_get_first_day($year, $month);
    $lastDay    = dol_get_last_day($year, $month);
    $monthLabel = dol_print_date($firstDay, '%B %Y');
    $fullName   = $employee->getFullName($langs, 0, 0);

    $creationStartDate = timesheet_get_creation_start_date($lastDay);
    $isCreatable       = !getDolGlobalInt('DOLISIRH_TIMESHEET_CHECK_DATE_END') || $creationStartDate <= dol_now();

    if ($isCreatable) {
        // No backtopage: once saved, the card opens the new timesheet
        $backToPage = dol_buildpath('/dolisirh/view/timesheet/timesheet_page.php', 1) . '?year=' . $year . '&month=' . $month;
        $firstDate  = dol_getdate($firstDay);
        $lastDate   = dol_getdate($lastDay);
        $url        = dol_buildpath('/dolisirh/view/timesheet/timesheet_card.php', 1) . '?' . http_build_query([
            'action'              => 'create',
            'fk_user_assign'      => (int) $employee->id,
            'label'               => $langs->transnoentities('TimeSheet') . ' ' . $monthLabel . ' ' . $fullName,
            'date_startday'       => $firstDate['mday'],
            'date_startmonth'     => $firstDate['mon'],
            'date_startyear'      => $firstDate['year'],
            'date_endday'         => $lastDate['mday'],
            'date_endmonth'       => $lastDate['mon'],
            'date_endyear'        => $lastDate['year'],
            'backtopageforcancel' => $backToPage,
        ], '', '&');

        $out     = '<a class="ts-emp-follow ts-emp-sent is-create" href="' . dol_escape_htmltag($url) . '">';
        $rowText = $langs->transnoentities('TimeSheetCreateFor', $monthLabel, $fullName);
    } else {
        $out     = '<div class="ts-emp-follow ts-emp-sent is-create-disabled">';
        $rowText = $langs->transnoentities('TimeSheetCreatableFrom', dol_print_date($creationStartDate, 'day'));
    }

    $out .= '<i class="fas fa-plus"></i>';
    $out .= '<span class="ts-emp-sent-date">' . dol_escape_htmltag($langs->transnoentities('TimeSheetCreate')) . '</span>';

    $out .= '<div class="ts-emp-follow-tooltip">';
    $out .= '<div class="ts-cal-tt-header">';
    $out .= '<span>' . dol_escape_htmltag($fullName) . '</span>';
    $out .= '<span class="ts-cal-tt-status cal-day-ko">' . dol_escape_htmltag($langs->transnoentities('NoTimeSheet')) . '</span>';
    $out .= '</div>';
    $out .= '<div class="ts-cal-tt-row"><span class="ts-cal-tt-left">' . dol_escape_htmltag($rowText) . '</span></div>';
    $out .= '</div>';
    $out .= ($isCreatable ? '</a>' : '</div>');

    return $out;
}

/**
 * Check if a user has logged time on days outside their declared working hours schedule
 * (e.g. Saturday or Sunday when schedule_<day> / workinghours_<day> are empty or 0).
 *
 * @param  int                $firstDayToShow Start timestamp of the period.
 * @param  int                $lastDayToShow  End timestamp of the period.
 * @param  Workinghours|array $workingHours   User working hours object or array.
 * @param  int                $userID         User ID.
 * @param  int[]              $taskIDs        Optional list of task IDs to filter on.
 * @return array                              Array of days with time spent outside declared working hours.
 */
function check_time_spent_outside_working_hours(int $firstDayToShow, int $lastDayToShow, $workingHours, int $userID, array $taskIDs = []): array
{
    global $db, $langs;

    if ($userID <= 0) {
        return [];
    }

    $startCursor = dol_mktime(0, 0, 0, (int) date('m', $firstDayToShow), (int) date('d', $firstDayToShow), (int) date('Y', $firstDayToShow), 'tzserver');
    $endCursor   = dol_mktime(0, 0, 0, (int) date('m', $lastDayToShow), (int) date('d', $lastDayToShow), (int) date('Y', $lastDayToShow), 'tzserver');
    $startDate   = date('Y-m-d', $startCursor);
    $endDate     = date('Y-m-d', $endCursor);

    $sql  = 'SELECT et.element_date, SUM(et.element_duration) AS total_duration';
    $sql .= ', ew.schedule_monday, ew.schedule_tuesday, ew.schedule_wednesday, ew.schedule_thursday, ew.schedule_friday, ew.schedule_saturday, ew.schedule_sunday';
    $sql .= ', ew.workinghours_monday, ew.workinghours_tuesday, ew.workinghours_wednesday, ew.workinghours_thursday, ew.workinghours_friday, ew.workinghours_saturday, ew.workinghours_sunday';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'element_time AS et';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task AS pt ON pt.rowid = et.fk_element';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'element_workinghours AS ew ON ew.element_id = et.fk_user AND ew.element_type = \'user\' AND ew.status = 1 AND ew.entity IN (' . getEntity('element_workinghours') . ')';
    $sql .= ' WHERE et.fk_user = ' . (int) $userID;
    $sql .= " AND et.elementtype = 'task'";
    $sql .= " AND et.element_date >= '" . $db->escape($startDate) . "'";
    $sql .= " AND et.element_date <= '" . $db->escape($endDate) . "'";
    if (!empty($taskIDs)) {
        $sql .= ' AND et.fk_element IN (' . $db->sanitize(implode(',', array_map('intval', $taskIDs))) . ')';
    }
    $sql .= ' GROUP BY et.element_date, ew.rowid';
    $sql .= ' HAVING SUM(et.element_duration) > 0';
    $sql .= ' ORDER BY et.element_date ASC';

    $outsideDays = [];
    $resql       = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $dayTs   = $db->jdate($obj->element_date);
            $dayKey  = date('Y-m-d', $dayTs);
            $weekday = dol_strtolower(date('l', $dayTs));
            $whProp  = 'workinghours_' . $weekday;

            $declaredMinutes = isset($obj->$whProp) ? (int) $obj->$whProp : dolisirh_working_hours_of_day($workingHours, $whProp);

            if ($declaredMinutes <= 0) {
                $duration = (int) $obj->total_duration;
                $dayLabel = dol_ucfirst(dol_print_date($dayTs, '%A %d/%m/%Y', 'tzserver', $langs));
                $outsideDays[$dayKey] = [
                    'date'      => $dayKey,
                    'timestamp' => $dayTs,
                    'duration'  => $duration,
                    'label'     => $dayLabel . ' (' . convertSecondToTime($duration, 'allhourmin') . ')',
                ];
            }
        }
        $db->free($resql);
    }

    return $outsideDays;
}

/**
 * Load the tasks of the HR project grouped into presence ('work_time') and absence ('no_work_time').
 *
 * @param  int   $hrProjectID HR project ID.
 * @return array              Array with 'work_time' => Task[], 'no_work_time' => Task[], 'all_ids' => int[].
 */
function timesheet_get_hr_project_tasks_by_type(int $hrProjectID): array
{
    global $db;

    $result = [
        'work_time'    => [],
        'no_work_time' => [],
        'all_ids'      => [],
    ];

    $configuredWorkTimeIDs   = get_hr_project_task_ids('work_time');
    $configuredNoWorkTimeIDs = get_hr_project_task_ids('no_work_time');
    $configuredAllIDs        = array_values(array_unique(array_merge($configuredWorkTimeIDs, $configuredNoWorkTimeIDs)));

    $whereParts = [];
    if ($hrProjectID > 0) {
        $whereParts[] = 'pt.fk_projet = ' . (int) $hrProjectID;
    }
    if (!empty($configuredAllIDs)) {
        $whereParts[] = 'pt.rowid IN (' . $db->sanitize(implode(',', array_map('intval', $configuredAllIDs))) . ')';
    }
    if (empty($whereParts)) {
        return $result;
    }

    $sql  = 'SELECT pt.rowid, pt.ref, pt.fk_projet, pt.fk_task_parent, pt.label, pt.description, pt.duration_effective, pt.planned_workload, pt.progress, pt.fk_statut, pt.dateo, pt.datee, pt.rang';
    $sql .= ', p.public AS project_public';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'projet_task AS pt';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet AS p ON p.rowid = pt.fk_projet';
    $sql .= ' WHERE (' . implode(' OR ', $whereParts) . ')';
    if ($hrProjectID > 0) {
        $sql .= ' AND pt.fk_projet = ' . (int) $hrProjectID;
    }
    $sql .= ' ORDER BY pt.rang ASC, pt.rowid ASC';

    $tasksByID = [];
    $resql     = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $taskObj                   = new Task($db);
            $taskObj->id               = (int) $obj->rowid;
            $taskObj->ref              = (string) $obj->ref;
            $taskObj->fk_project       = (int) $obj->fk_projet;
            $taskObj->fk_task_parent   = (int) $obj->fk_task_parent;
            $taskObj->label            = (string) $obj->label;
            $taskObj->description      = (string) $obj->description;
            $taskObj->duration         = (int) $obj->duration_effective;
            $taskObj->planned_workload = (int) $obj->planned_workload;
            $taskObj->progress         = (int) $obj->progress;
            $taskObj->fk_statut        = (int) $obj->fk_statut;
            $taskObj->date_start       = $db->jdate($obj->dateo);
            $taskObj->date_end         = $db->jdate($obj->datee);
            $taskObj->rang             = (int) $obj->rang;
            $taskObj->public           = (int) $obj->project_public;

            $tasksByID[$taskObj->id] = $taskObj;
        }
        $db->free($resql);
    }

    // First place configured HR tasks in their defined order
    $placedIDs = [];
    foreach ($configuredWorkTimeIDs as $tid) {
        if (isset($tasksByID[$tid])) {
            $result['work_time'][] = $tasksByID[$tid];
            $placedIDs[$tid]       = true;
        }
    }
    foreach ($configuredNoWorkTimeIDs as $tid) {
        if (isset($tasksByID[$tid])) {
            $result['no_work_time'][] = $tasksByID[$tid];
            $placedIDs[$tid]          = true;
        }
    }

    // Classify any remaining tasks of the HR project by label
    foreach ($tasksByID as $tid => $taskObj) {
        if (isset($placedIDs[$tid])) {
            continue;
        }
        $labelLower = dol_strtolower($taskObj->label);
        $isPresence = (
            strpos($labelLower, 'temps de travail') !== false
            || strpos($labelLower, 'work time') !== false
            || strpos($labelLower, 'formation') !== false
            || strpos($labelLower, 'training') !== false
            || strpos($labelLower, 'déplacement') !== false
            || strpos($labelLower, 'deplacement') !== false
            || strpos($labelLower, 'travel') !== false
            || strpos($labelLower, 'délégation') !== false
            || strpos($labelLower, 'delegation') !== false
            || strpos($labelLower, 'cse') !== false
        ) && strpos($labelLower, 'no work time') === false && strpos($labelLower, 'hors temps') === false;

        if ($isPresence) {
            $result['work_time'][] = $taskObj;
        } else {
            $result['no_work_time'][] = $taskObj;
        }
    }

    $result['all_ids'] = array_keys($tasksByID);

    return $result;
}
