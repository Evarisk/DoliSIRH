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
 * \file    lib/dolisirh_timesheet_rights.lib.php
 * \ingroup dolisirh
 * \brief   Which timesheets a user may reach: their own, those of the people they manage, or all of them
 *
 * The right timesheet/read opens the timesheet pages on one's own timesheets, read_subordinates and read_all widen it.
 * The rights to write and to delete apply to the timesheets the user may read.
 */

/**
 * Users whose timesheets may be read.
 *
 * @param  User       $user User
 * @return int[]|null       User ids, null for everybody
 */
function timesheet_get_readable_user_ids(User $user): ?array
{
    if (!$user->hasRight('dolisirh', 'timesheet', 'read')) {
        return [];
    }

    // Until the module is enabled again after the update, read_all does not exist: read keeps its former meaning, all of them
    if ($user->admin || !getDolGlobalInt('DOLISIRH_TIMESHEET_RIGHTS_BY_SCOPE') || $user->hasRight('dolisirh', 'timesheet', 'read_all')) {
        return null;
    }

    if ($user->hasRight('dolisirh', 'timesheet', 'read_subordinates')) {
        return array_map('intval', array_values($user->getAllChildIds(1)));
    }

    return [(int) $user->id];
}

/**
 * Whether the timesheets of an employee may be read.
 *
 * @param  User $user       User
 * @param  int  $employeeID Employee the timesheet is assigned to
 * @return bool
 */
function timesheet_is_user_readable(User $user, int $employeeID): bool
{
    $userIDs = timesheet_get_readable_user_ids($user);

    return $userIDs === null || in_array($employeeID, $userIDs, true);
}

/**
 * SQL condition keeping the employees whose timesheets may be read.
 *
 * @param  User   $user  User
 * @param  string $field SQL field holding the employee id
 * @return string        Condition starting with AND, empty for everybody
 */
function timesheet_get_readable_sql(User $user, string $field): string
{
    $userIDs = timesheet_get_readable_user_ids($user);
    if ($userIDs === null) {
        return '';
    }

    return ' AND ' . $field . ' IN (' . (implode(',', $userIDs) ?: '0') . ')';
}

/**
 * Whether a file of the module may be downloaded: a file of a timesheet follows the right to read the timesheet.
 *
 * @param  DoliDB $db       Database handler
 * @param  User   $user     User
 * @param  string $filePath File, relative to the documents directory of the module
 * @param  int    $entity   Entity of the file
 * @return bool
 */
function timesheet_is_file_readable(DoliDB $db, User $user, string $filePath, int $entity): bool
{
    // timesheet/<ref>/... for the attached files, timesheetdocument/<ref>/... for the generated ones
    // "./" and "//" are dropped: they reach the same file and would hide the directory
    $pathParts = array_values(array_diff(explode('/', str_replace('\\', '/', $filePath)), ['', '.']));
    if (!in_array(strtolower($pathParts[0] ?? ''), ['timesheet', 'timesheetdocument'], true) || timesheet_get_readable_user_ids($user) === null) {
        return true;
    }

    $sql   = 'SELECT t.fk_user_assign FROM ' . MAIN_DB_PREFIX . 'dolisirh_timesheet AS t';
    $sql  .= " WHERE t.ref = '" . $db->escape($pathParts[1] ?? '') . "'";
    $sql  .= ' AND t.entity = ' . $entity;
    $resql = $db->query($sql);
    $obj   = $resql ? $db->fetch_object($resql) : null;

    return $obj && timesheet_is_user_readable($user, (int) $obj->fk_user_assign);
}
