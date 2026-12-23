<?php
/* Copyright (C) 2026 EVARISK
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
 * \file    lib/dolisirh_timesheet_clock.lib.php
 * \ingroup dolisirh
 * \brief   Clock the days selected on the timesheets page (view/timesheet/timesheet_page.php), for one or several employees.
 *          Same choices and same rules as the mobile app: a project takes the time on its default task, the HR project by task.
 */

// Load DoliSIRH libraries.
require_once __DIR__ . '/dolisirh_pwa.lib.php';
require_once __DIR__ . '/dolisirh_timesheet_rights.lib.php';
require_once __DIR__ . '/../class/timesheet.class.php';

/**
 * Most days clocked at once: a hundred employees over a whole month.
 */
const DOLISIRH_TIMESHEET_CLOCK_MAX_DAYS = 3100;

/**
 * What the time may be clocked on: presence and absence tasks of the HR project, then the open projects.
 *
 * @param  DoliDB    $db    Database handler
 * @param  Translate $langs Translation object
 * @return array<string, array<string, string>> Label by key (task:ID or project:ID), by group label. project:0 is the "Divers" project not created yet
 */
function timesheet_get_clock_targets(DoliDB $db, Translate $langs): array
{
    $hrProjectID = getDolGlobalInt('DOLISIRH_HR_PROJECT');
    $hrTasks     = timesheet_get_hr_project_tasks_by_type($hrProjectID);
    $targets     = [];

    foreach (['work_time' => 'PwaClockPresence', 'no_work_time' => 'PwaClockAbsence'] as $type => $groupLabel) {
        foreach ($hrTasks[$type] as $hrTask) {
            $targets[$langs->transnoentities($groupLabel)]['task:' . (int) $hrTask->id] = (string) $hrTask->label;
        }
    }

    // The "Divers" project first, as in the app
    $miscProject  = dolisirh_pwa_fetch_misc_project($db);
    $projectGroup = $langs->transnoentities('Projects');
    if ($miscProject !== null) {
        $targets[$projectGroup]['project:' . (int) $miscProject->id] = $miscProject->ref . ' - ' . $miscProject->title;
    } else {
        $targets[$projectGroup]['project:0'] = $langs->transnoentities('PwaMiscProjectTitle');
    }

    $sql   = 'SELECT p.rowid, p.ref, p.title FROM ' . MAIN_DB_PREFIX . 'projet AS p';
    $sql  .= ' WHERE p.entity IN (' . getEntity('project') . ') AND p.fk_statut = ' . Project::STATUS_VALIDATED;
    $sql  .= ' AND p.rowid <> ' . $hrProjectID;
    $sql  .= ' ORDER BY p.ref DESC';
    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            // += keeps the "Divers" project at its place
            $targets[$projectGroup] += ['project:' . (int) $obj->rowid => $obj->ref . ' - ' . $obj->title];
        }
        $db->free($resql);
    }

    return $targets;
}

/**
 * Whether a timesheet locked or archived covers a day: the day takes no more time.
 *
 * @param  DoliDB $db     Database handler
 * @param  int    $userID Employee
 * @param  string $day    Day (YYYY-MM-DD)
 * @return bool
 */
function timesheet_is_day_locked(DoliDB $db, int $userID, string $day): bool
{
    $sql   = 'SELECT t.rowid FROM ' . MAIN_DB_PREFIX . 'dolisirh_timesheet AS t';
    $sql  .= ' WHERE t.fk_user_assign = ' . $userID . ' AND t.status >= ' . TimeSheet::STATUS_LOCKED;
    $sql  .= ' AND t.entity IN (' . getEntity('timesheet') . ')';
    $sql  .= " AND t.date_start <= '" . $db->escape($day) . " 23:59:59' AND t.date_end >= '" . $db->escape($day) . " 00:00:00'";
    $resql = $db->query($sql);

    return !$resql || $db->num_rows($resql) > 0;
}

/**
 * Task taking the time of a choice of timesheet_get_clock_targets(), the default task of a project created if missing.
 *
 * @param  DoliDB    $db     Database handler
 * @param  Translate $langs  Translation object
 * @param  User      $user   Logged in user
 * @param  string    $target task:ID or project:ID
 * @return Task|null         Null when the choice takes no time
 */
function timesheet_get_clock_task(DoliDB $db, Translate $langs, User $user, string $target): ?Task
{
    if (!preg_match('/^(task|project):(\d+)$/', $target, $matches)) {
        return null;
    }

    $taskID = (int) $matches[2];
    if ($matches[1] === 'project') {
        $projectID = (int) $matches[2];
        $project   = $projectID > 0 ? dolisirh_pwa_fetch_project_for_time($db, $projectID) : dolisirh_pwa_get_or_create_misc_project($db, $langs, $user);
        if ($project === null || dolisirh_pwa_is_hr_project((int) $project->id)) {
            return null;
        }
        $taskID = dolisirh_pwa_get_default_task($db, $user, $project);
    } elseif (!in_array($taskID, array_map('intval', timesheet_get_hr_project_tasks_by_type(getDolGlobalInt('DOLISIRH_HR_PROJECT'))['all_ids']), true)) {
        return null;
    }

    $taskAndProject = dolisirh_pwa_fetch_task_for_time($db, $taskID);

    return $taskAndProject === null ? null : $taskAndProject[0];
}

/**
 * Clock several days, for one or several employees: all of them, or none when one is refused.
 *
 * @param  DoliDB    $db       Database handler
 * @param  Translate $langs    Translation object
 * @param  User      $user     Logged in user
 * @param  array     $days     Days selected, each [user_id, date (YYYY-MM-DD)], with its own duration in seconds if any
 * @param  string    $target   What the time is clocked on, see timesheet_get_clock_targets()
 * @param  int       $duration Duration of the days without their own, in seconds
 * @param  string    $note     Comment, may be empty
 * @return array{created: int, error: string} Number of entries created, error to show when it is 0
 * @throws Exception
 */
function timesheet_clock_days(DoliDB $db, Translate $langs, User $user, array $days, string $target, int $duration, string $note): array
{
    $refuse = static function (string $error): array {
        return ['created' => 0, 'error' => $error];
    };

    if (empty($days)) {
        return $refuse($langs->transnoentities('TimeSheetClockNoDay'));
    }
    if (count($days) > DOLISIRH_TIMESHEET_CLOCK_MAX_DAYS) {
        return $refuse($langs->transnoentities('TimeSheetClockTooManyDays', (string) DOLISIRH_TIMESHEET_CLOCK_MAX_DAYS));
    }

    // Everything is checked before anything is written. The key drops a day sent twice
    $selection = [];
    $allowed   = [];
    foreach ($days as $day) {
        $userID = is_array($day) ? (int) ($day['user_id'] ?? 0) : 0;
        $date   = is_array($day) && is_string($day['date'] ?? null) ? $day['date'] : '';
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return $refuse($langs->transnoentities('TimeSheetClockNoDay'));
        }

        $dayDuration = isset($day['duration']) ? (int) $day['duration'] : $duration;
        if ($dayDuration <= 0 || $dayDuration > 86400) {
            return $refuse($langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('Duration')));
        }

        if (!isset($allowed[$userID])) {
            $allowed[$userID] = timesheet_is_user_readable($user, $userID) && dolisirh_can_clock_for($db, $user, $userID);
        }
        if (!$allowed[$userID]) {
            return $refuse($langs->transnoentities('NotEnoughPermissions'));
        }
        if (timesheet_is_day_locked($db, $userID, $date)) {
            return $refuse($langs->transnoentities('TimeSheetClockLocked', $parts[3] . '/' . $parts[2] . '/' . $parts[1]));
        }

        $selection[$userID][$date] = [
            'timestamp' => (int) dol_mktime(12, 0, 0, (int) $parts[2], (int) $parts[3], (int) $parts[1], 'tzserver'),
            'duration'  => $dayDuration
        ];
    }

    $db->begin();

    $task = timesheet_get_clock_task($db, $langs, $user, $target);
    if ($task === null) {
        $db->rollback();
        return $refuse($langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('TimeSheetClockTarget')));
    }

    $created = 0;
    foreach ($selection as $userID => $userDays) {
        $employee = new User($db);
        if ($employee->fetch($userID) <= 0) {
            $db->rollback();
            return $refuse($langs->transnoentities('NotEnoughPermissions'));
        }
        dolisirh_pwa_ensure_contributor($db, $employee, (int) $task->fk_project, (int) $task->id);

        foreach ($userDays as $userDay) {
            $task->timespent_duration = $userDay['duration'];
            $task->timespent_note     = $note;
            $task->timespent_fk_user  = $userID;
            if (dolisirh_add_time_spent($task, $user, $userDay['timestamp']) <= 0) {
                $db->rollback();
                return $refuse($task->error ?: $langs->transnoentities('Error'));
            }
            $created++;
        }
    }

    $db->commit();

    return ['created' => $created, 'error' => ''];
}
