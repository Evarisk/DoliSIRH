<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * \file    lib/dolisirh_pwa.lib.php
 * \ingroup dolisirh
 * \brief   Library of helper functions for the DoliSIRH Time Tracking PWA
 */

require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';

dol_include_once('/saturne/lib/medias.lib.php');

require_once __DIR__ . '/../class/workinghours.class.php';
require_once __DIR__ . '/dolisirh_function.lib.php';
require_once __DIR__ . '/dolisirh_timespent.lib.php';
require_once __DIR__ . '/dolisirh_timesheet.lib.php';

/**
 * Prefix given to a media stored in the task folder, so the time entry it was taken for is found again.
 */
const DOLISIRH_PWA_MEDIA_PREFIX = 'ts';

/**
 * User parameter holding the time entries started in the Pointer tab and not stopped yet.
 */
const DOLISIRH_PWA_RUNNING_PARAM = 'DOLISIRH_PWA_RUNNING';

/**
 * Prefix of the default task of a project, SPJ_<project title>, shared with the browser extension.
 */
const DOLISIRH_PWA_DEFAULT_TASK_PREFIX = 'SPJ_';

/**
 * Constant holding the "Divers" project, which takes the time clocked without choosing a project.
 */
const DOLISIRH_PWA_MISC_PROJECT_CONST = 'DOLISIRH_PWA_MISC_PROJECT';

/**
 * People the user may clock for, themselves aside: every active employee with the right, nobody without it.
 *
 * @param  DoliDB    $db    Database handler
 * @param  Translate $langs Translation object
 * @param  User      $user  Logged in user
 * @return array            List of [id, name, job, photo], sorted by name
 */
function dolisirh_pwa_get_clockable_people(DoliDB $db, Translate $langs, User $user): array
{
	if (!dolisirh_can_clock_for_everyone($user)) {
		return [];
	}

	$sql  = 'SELECT u.rowid, u.entity, u.lastname, u.firstname, u.job, u.photo FROM ' . MAIN_DB_PREFIX . 'user as u';
	$sql .= ' WHERE ' . dolisirh_clockable_people_sql() . ' AND u.rowid <> ' . ((int) $user->id);

	$people = [];
	$resql  = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			// Filled from the row: a fetch per employee would slow the opening of the app down
			$person            = new User($db);
			$person->id        = (int) $obj->rowid;
			$person->entity    = (int) $obj->entity;
			$person->lastname  = (string) $obj->lastname;
			$person->firstname = (string) $obj->firstname;
			$person->photo     = (string) $obj->photo;

			$people[] = [
				'id'    => $person->id,
				'name'  => $person->getFullName($langs),
				'job'   => (string) $obj->job,
				'photo' => dolisirh_pwa_user_photo($person),
			];
		}
		$db->free($resql);
	}

	usort($people, function (array $a, array $b): int {
		return strcasecmp($a['name'], $b['name']);
	});

	return $people;
}

/**
 * Photo of a user, as its small thumbnail, for the list of the people one may clock for.
 *
 * @param  User   $member User
 * @return string         Image URL, empty without photo
 */
function dolisirh_pwa_user_photo(User $member): string
{
	global $conf;

	if (empty($member->photo) || empty($conf->user->dir_output)) {
		return '';
	}

	$dir  = get_exdir(0, 0, 0, 0, $member, 'user') . 'photos/';
	$file = $dir . getImageFileNameForSize($member->photo, '_small');
	if (!dol_is_file($conf->user->dir_output . '/' . $file)) {
		$file = $dir . $member->photo;
		if (!dol_is_file($conf->user->dir_output . '/' . $file)) {
			return '';
		}
	}

	return DOL_URL_ROOT . '/viewimage.php?modulepart=userphoto&entity=' . ((int) $member->entity) . '&file=' . urlencode($file);
}

/**
 * User the app clocks for: the logged in user, or any active employee with the right to clock for everyone.
 *
 * @param  DoliDB    $db        Database handler
 * @param  User      $user      Logged in user
 * @param  int       $forUserId Asked user ID, 0 for the logged in user
 * @return User|null            Null when the logged in user may not clock for the asked one
 */
function dolisirh_pwa_get_acting_user(DoliDB $db, User $user, int $forUserId): ?User
{
	if ($forUserId <= 0 || $forUserId === (int) $user->id) {
		return $user;
	}

	if (!dolisirh_can_clock_for($db, $user, $forUserId)) {
		return null;
	}

	$actingUser = new User($db);
	if ($actingUser->fetch($forUserId) <= 0) {
		return null;
	}

	return $actingUser;
}

/**
 * "Divers" project of the app: the one of the setup while it is open.
 *
 * @param  DoliDB       $db Database handler
 * @return Project|null     Null when none is set or the one set is closed or deleted
 */
function dolisirh_pwa_fetch_misc_project(DoliDB $db): ?Project
{
	$projectId = getDolGlobalInt(DOLISIRH_PWA_MISC_PROJECT_CONST);
	if ($projectId <= 0 || dolisirh_pwa_is_hr_project($projectId)) {
		return null;
	}

	return dolisirh_pwa_fetch_project_for_time($db, $projectId);
}

/**
 * "Divers" project of the app, created the first time someone clocks without choosing a project: public, so that
 * everyone sees it, and kept in the setup of the module.
 *
 * @param  DoliDB       $db    Database handler
 * @param  Translate    $langs Translation object
 * @param  User         $user  Logged in user, author of the project
 * @return Project|null        Null when it cannot be created
 */
function dolisirh_pwa_get_or_create_misc_project(DoliDB $db, Translate $langs, User $user): ?Project
{
	global $conf;

	$project = dolisirh_pwa_fetch_misc_project($db);
	if ($project !== null) {
		return $project;
	}

	require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

	$project              = new Project($db);
	$project->title       = $langs->transnoentities('PwaMiscProjectTitle');
	$project->description = $langs->transnoentities('PwaMiscProjectDescription');
	$project->public      = 1;
	$project->usage_task  = 1;
	$project->date_c      = dol_now();
	$project->date_start  = dol_now();
	$project->status      = Project::STATUS_VALIDATED;
	$project->statut      = Project::STATUS_VALIDATED;
	$project->ref         = 'PJ' . date('ym') . '-0001';

	$projectRefClass = getDolGlobalString('PROJECT_ADDON', 'mod_project_simple');
	if (is_readable(DOL_DOCUMENT_ROOT . '/core/modules/project/' . $projectRefClass . '.php')) {
		require_once DOL_DOCUMENT_ROOT . '/core/modules/project/' . $projectRefClass . '.php';
		$modProject   = new $projectRefClass();
		$project->ref = $modProject->getNextValue(null, $project);
	}

	if ($project->create($user) <= 0) {
		dol_syslog(__FUNCTION__ . ' ' . $project->errorsToString(), LOG_ERR);
		return null;
	}

	dolibarr_set_const($db, DOLISIRH_PWA_MISC_PROJECT_CONST, $project->id, 'integer', 0, '', $conf->entity);

	return $project;
}

/**
 * Sub-directory of the DoliSIRH documents holding the medias picked before the time entry exists.
 *
 * @param  string $token Saturne upload token of the user session
 * @return string        Sub-directory, relative to the DoliSIRH documents
 */
function dolisirh_pwa_temp_sub_dir(string $token): string
{
	return 'pwa/' . $token;
}

/**
 * Sub-directory of the files joined to the time entry. They wait apart from the photos and voice notes:
 * the Saturne file list shows every file of its folder.
 *
 * @param  string $subDir Temporary sub-directory of the session
 * @return string         Sub-directory, relative to the DoliSIRH documents
 */
function dolisirh_pwa_files_sub_dir(string $subDir): string
{
	return $subDir . '/files';
}

/**
 * Whether a project is the HR project, whose time records the presence of the user.
 *
 * @param  int  $projectId Project ID
 * @return bool
 */
function dolisirh_pwa_is_hr_project(int $projectId): bool
{
	return getDolGlobalInt('DOLISIRH_HR_PROJECT') > 0 && $projectId === getDolGlobalInt('DOLISIRH_HR_PROJECT');
}

/**
 * Whether a task is the default one of its project, by its label starting with SPJ_, SPJ- or SPJ and a space,
 * as the browser extension reads it. The app never names it: it shows the project instead.
 *
 * @param  string $label Task label
 * @return bool
 */
function dolisirh_pwa_is_default_task(string $label): bool
{
	return (bool) preg_match('/^SPJ[_ -]/i', trim($label));
}

/**
 * Project the user may spend time on from the PWA: visible in the entity and not closed.
 * The HR project may stay a draft.
 *
 * @param  DoliDB       $db        Database handler
 * @param  int          $projectId Project ID
 * @return Project|null            Null when no time can be spent on the project
 */
function dolisirh_pwa_fetch_project_for_time(DoliDB $db, int $projectId): ?Project
{
	$project = new Project($db);
	if ($projectId <= 0 || $project->fetch($projectId) <= 0 || (int) $project->status === Project::STATUS_CLOSED || !in_array((int) $project->entity, explode(',', getEntity('project')))) {
		return null;
	}

	return $project;
}

/**
 * Task the user may spend time on from the PWA, with its project.
 *
 * @param  DoliDB     $db     Database handler
 * @param  int        $taskId Task ID
 * @return array|null         [Task, Project], null when no time can be spent on the task
 */
function dolisirh_pwa_fetch_task_for_time(DoliDB $db, int $taskId): ?array
{
	$task = new Task($db);
	if ($taskId <= 0 || $task->fetch($taskId) <= 0) {
		return null;
	}

	$project = dolisirh_pwa_fetch_project_for_time($db, (int) $task->fk_project);
	if ($project === null) {
		return null;
	}

	return [$task, $project];
}

/**
 * Time entries started in the Pointer tab and not stopped yet, as stored: task, day and start time.
 * They are kept on the server, so a closed app or another device finds them again.
 *
 * @param  DoliDB $db   Database handler
 * @param  Conf   $conf Dolibarr configuration
 * @param  User   $user User
 * @return array        List of [task_id, date (YYYY-MM-DD), start_hm (HH:MM)]
 */
function dolisirh_pwa_read_running(DoliDB $db, Conf $conf, User $user): array
{
	// Read in the entity it is written to: main.inc.php loads the user parameters of the login entity only
	$sql  = 'SELECT value FROM ' . MAIN_DB_PREFIX . 'user_param';
	$sql .= ' WHERE fk_user = ' . ((int) $user->id) . ' AND entity = ' . ((int) $conf->entity);
	$sql .= " AND param = '" . $db->escape(DOLISIRH_PWA_RUNNING_PARAM) . "'";

	$resql   = $db->query($sql);
	$obj     = $resql ? $db->fetch_object($resql) : null;
	$stored  = $obj ? json_decode((string) $obj->value, true) : [];
	$running = [];
	foreach (is_array($stored) ? $stored : [] as $entry) {
		if (!is_array($entry) || (int) ($entry['task_id'] ?? 0) <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($entry['date'] ?? '')) || dolisirh_pwa_parse_clock_time((string) ($entry['start_hm'] ?? '')) < 0) {
			continue;
		}
		$running[] = ['task_id' => (int) $entry['task_id'], 'date' => (string) $entry['date'], 'start_hm' => (string) $entry['start_hm']];
	}

	return $running;
}

/**
 * Store the time entries started and not stopped yet.
 *
 * @param  DoliDB $db      Database handler
 * @param  Conf   $conf    Dolibarr configuration
 * @param  User   $user    User
 * @param  array  $running List of [task_id, date, start_hm], more keys are dropped
 * @return bool
 */
function dolisirh_pwa_write_running(DoliDB $db, Conf $conf, User $user, array $running): bool
{
	require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';

	$stored = [];
	foreach ($running as $entry) {
		$stored[] = ['task_id' => (int) $entry['task_id'], 'date' => (string) $entry['date'], 'start_hm' => (string) $entry['start_hm']];
	}

	// An empty value removes the parameter
	return dol_set_user_param($db, $conf, $user, [DOLISIRH_PWA_RUNNING_PARAM => empty($stored) ? '' : (string) json_encode($stored)], (int) $conf->entity) > 0;
}

/**
 * Time entries started and not stopped yet, with their task and project. The PWA starts one at a time.
 *
 * @param  DoliDB $db   Database handler
 * @param  Conf   $conf Dolibarr configuration
 * @param  User   $user User
 * @return array        List of running entries
 */
function dolisirh_pwa_get_running(DoliDB $db, Conf $conf, User $user): array
{
	$running = [];
	foreach (dolisirh_pwa_read_running($db, $conf, $user) as $entry) {
		// A task deleted or a project closed in the meantime takes no more time
		$taskAndProject = dolisirh_pwa_fetch_task_for_time($db, $entry['task_id']);
		if ($taskAndProject === null) {
			continue;
		}
		[$task, $project] = $taskAndProject;

		$running[] = $entry + [
			'task_ref'      => (string) $task->ref,
			'task_label'    => (string) $task->label,
			'task_url'      => DOL_URL_ROOT . '/projet/tasks/time.php?id=' . (int) $task->id,
			'project_id'    => (int) $project->id,
			'project_ref'   => (string) $project->ref,
			'project_title' => (string) $project->title,
			'is_hr'         => dolisirh_pwa_is_hr_project((int) $project->id),
			'is_default'    => dolisirh_pwa_is_default_task((string) $task->label),
		];
	}

	return $running;
}

/**
 * Remove the temporary media folders left behind by sessions that never saved their time entry.
 *
 * @param  Conf   $conf      Dolibarr configuration
 * @param  string $keepToken Upload token of the current session, whose folder is kept
 * @return void
 */
function dolisirh_pwa_purge_temp_dirs(Conf $conf, string $keepToken): void
{
	if (empty($conf->dolisirh->dir_output)) {
		return;
	}

	$tempRoot = $conf->dolisirh->dir_output . '/pwa';
	if (!dol_is_dir($tempRoot)) {
		return;
	}

	$limit = dol_now() - 2 * 86400;
	// dol_dir_list() only reads the dates when asked to sort on them: without it every folder looks old
	foreach (dol_dir_list($tempRoot, 'directories', 0, '', null, 'date') as $dir) {
		if ((int) $dir['date'] < $limit && $dir['name'] !== $keepToken && preg_match('/^[a-f0-9]{64}$/', $dir['name'])) {
			dol_delete_dir_recursive($dir['fullname']);
		}
	}
}

/**
 * Render the Saturne media upload block for the Pointer tab of the DoliSIRH PWA: photos taken or picked on
 * the device, files and voice notes.
 *
 * @param  string $subDir Upload subfolder under the DoliSIRH documents
 * @return string         HTML of the media upload block
 */
function dolisirh_pwa_media_block(string $subDir): string
{
	return saturne_render_media_block('dolisirh', $subDir, 'pwa-timespent', '', ['show_photo' => true, 'show_file' => true, 'file_sub_dir' => dolisirh_pwa_files_sub_dir($subDir), 'show_audio' => true, 'show_ai' => false]);
}

/**
 * Parse a HH:MM clock time into minutes since midnight.
 *
 * @param  string $hm Clock time in HH:MM format
 * @return int        Minutes since midnight, -1 when the value is not a clock time
 */
function dolisirh_pwa_parse_clock_time(string $hm): int
{
	if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($hm), $matches)) {
		return -1;
	}

	return ((int) $matches[1]) * 60 + (int) $matches[2];
}

/**
 * Extension matching the real content of a recorded voice note.
 * The Saturne recorder names every recording .wav whereas browsers record WebM or MP4.
 *
 * @param  string $filePath Full path of the recording
 * @return string           Extension without the dot
 */
function dolisirh_pwa_audio_extension(string $filePath): string
{
	$mime = '';
	if (function_exists('finfo_open')) {
		$finfo = finfo_open(FILEINFO_MIME_TYPE);
		if ($finfo) {
			$mime = (string) finfo_file($finfo, $filePath);
			finfo_close($finfo);
		}
	}

	$extensions = [
		'video/webm' => 'webm',
		'audio/webm' => 'webm',
		'audio/ogg'  => 'ogg',
		'video/ogg'  => 'ogg',
		'video/mp4'  => 'm4a',
		'audio/mp4'  => 'm4a',
		'audio/x-m4a' => 'm4a',
		'audio/mpeg' => 'mp3',
	];

	return $extensions[$mime] ?? (string) pathinfo($filePath, PATHINFO_EXTENSION);
}

/**
 * Documents folder of a task, where the medias of its time entries are stored.
 *
 * @param  Conf   $conf       Dolibarr configuration
 * @param  string $projectRef Project reference
 * @param  string $taskRef    Task reference
 * @return string             Full path of the folder
 */
function dolisirh_pwa_task_dir(Conf $conf, string $projectRef, string $taskRef): string
{
	return $conf->project->multidir_output[$conf->entity] . '/' . dol_sanitizeFileName($projectRef) . '/' . dol_sanitizeFileName($taskRef);
}

/**
 * Photo of a project shown by the project picker: the first image of its documents, as its thumbnail when there is one.
 * The images of its tasks, stored in sub-folders, are not looked at.
 *
 * @param  Conf   $conf       Dolibarr configuration
 * @param  int    $entity     Entity of the project
 * @param  string $projectRef Project reference
 * @return string             Image URL, empty without image
 */
function dolisirh_pwa_project_photo(Conf $conf, int $entity, string $projectRef): string
{
	$outputDir = $conf->project->multidir_output[$entity] ?? $conf->project->dir_output;
	$refDir    = dol_sanitizeFileName($projectRef);
	$dir       = $outputDir . '/' . $refDir;
	if (!is_dir($dir)) {
		return '';
	}

	$images = dol_dir_list($dir, 'files', 0, '\.(png|jpe?g|gif|webp)$', '(\.meta|_preview.*\.png)$', 'name', SORT_ASC, 0, 1);
	if (empty($images)) {
		return '';
	}

	$thumb = getImageFileNameForSize($images[0]['name'], '_small');
	$file  = dol_is_file($dir . '/' . $thumb) ? $thumb : $images[0]['name'];

	return DOL_URL_ROOT . '/viewimage.php?modulepart=project&entity=' . $entity . '&file=' . urlencode($refDir . '/' . $file);
}

/**
 * Move the medias picked in the PWA to the documents of the task, named after the time entry.
 *
 * @param  Conf    $conf        Dolibarr configuration
 * @param  string  $subDir      Temporary upload sub-directory of the DoliSIRH documents
 * @param  Project $project     Project of the task
 * @param  Task    $task        Task the time was spent on
 * @param  int     $timeSpentId Time entry ID
 * @return string[]             Names of the stored files
 */
function dolisirh_pwa_attach_medias(Conf $conf, string $subDir, Project $project, Task $task, int $timeSpentId): array
{
	$tempDir = $conf->dolisirh->dir_output . '/' . $subDir;
	if (!dol_is_dir($tempDir)) {
		return [];
	}

	$taskDir = dolisirh_pwa_task_dir($conf, (string) $project->ref, (string) $task->ref);
	if (!dol_is_dir($taskDir)) {
		dol_mkdir($taskDir);
	}

	// Photos and voice notes from the session folder, files of any type from their own folder
	$medias = [];
	foreach (dol_dir_list($tempDir, 'files', 0, '', '(\.meta|_preview.*\.png)$', 'date', SORT_ASC) as $file) {
		$isImage = image_format_supported($file['name']) >= 0;
		$isAudio = (bool) preg_match('/\.(wav|mp3|ogg|m4a|webm)$/i', $file['name']);
		if ($isImage || $isAudio) {
			$medias[] = [$file, $isImage, $isAudio];
		}
	}
	$filesDir = $conf->dolisirh->dir_output . '/' . dolisirh_pwa_files_sub_dir($subDir);
	if (dol_is_dir($filesDir)) {
		foreach (dol_dir_list($filesDir, 'files', 0, '', '(\.meta|_preview.*\.png)$', 'date', SORT_ASC) as $file) {
			$medias[] = [$file, false, false];
		}
	}

	$storedFiles = [];
	foreach ($medias as [$file, $isImage, $isAudio]) {
		$fileName = dol_sanitizeFileName($file['name']);
		if ($isAudio) {
			$fileName = pathinfo($fileName, PATHINFO_FILENAME) . '.' . dolisirh_pwa_audio_extension($file['fullname']);
		}
		$fileName = DOLISIRH_PWA_MEDIA_PREFIX . $timeSpentId . '_' . $fileName;
		$destFile = $taskDir . '/' . $fileName;

		$moreInfo = ['gen_or_uploaded' => 'uploaded', 'src_object_type' => $task->table_element, 'src_object_id' => $task->id];
		if (!dol_move($file['fullname'], $destFile, '0', 1, 0, 1, $moreInfo)) {
			continue;
		}

		if ($isImage) {
			vignette($destFile, 160, 120, '_mini');
			vignette($destFile, 480, 270, '_small');
		}
		$storedFiles[] = $fileName;
	}

	return $storedFiles;
}

/**
 * Delete the medias of a time entry, with their thumbnails, from the documents of its task.
 *
 * @param  Conf   $conf        Dolibarr configuration
 * @param  string $projectRef  Project reference
 * @param  string $taskRef     Task reference
 * @param  int    $timeSpentId Time entry ID
 * @return void
 */
function dolisirh_pwa_delete_entry_medias(Conf $conf, string $projectRef, string $taskRef, int $timeSpentId): void
{
	$taskDir = dolisirh_pwa_task_dir($conf, $projectRef, $taskRef);
	if ($timeSpentId <= 0 || !dol_is_dir($taskDir)) {
		return;
	}

	foreach (dol_dir_list($taskDir, 'files', 0, '^' . DOLISIRH_PWA_MEDIA_PREFIX . $timeSpentId . '_') as $file) {
		if (image_format_supported($file['name']) >= 0) {
			foreach (['_mini', '_small'] as $size) {
				$thumbFile = $taskDir . '/' . getImageFileNameForSize($file['name'], $size);
				if (dol_is_file($thumbFile)) {
					dol_delete_file($thumbFile, 0, 0, 0, null, false, 0);
				}
			}
		}
		dol_delete_file($file['fullname']);
	}
}

/**
 * Medias attached to time entries, read from the documents of their tasks.
 *
 * @param  Conf  $conf    Dolibarr configuration
 * @param  array $entries Time entries (id, project_ref, task_ref)
 * @return array          Map of time entry ID => list of medias (type, name, url, thumb)
 */
function dolisirh_pwa_get_entries_medias(Conf $conf, array $entries): array
{
	$entriesByDir = [];
	foreach ($entries as $entry) {
		$key                          = $entry['project_ref'] . '/' . $entry['task_ref'];
		$entriesByDir[$key][$entry['id']] = true;
	}

	$medias = [];
	foreach ($entriesByDir as $relativeDir => $entryIds) {
		[$projectRef, $taskRef] = explode('/', $relativeDir, 2);
		$taskDir = dolisirh_pwa_task_dir($conf, $projectRef, $taskRef);
		if (!dol_is_dir($taskDir)) {
			continue;
		}

		$urlDir = dol_sanitizeFileName($projectRef) . '/' . dol_sanitizeFileName($taskRef);
		$files  = dol_dir_list($taskDir, 'files', 0, '^' . DOLISIRH_PWA_MEDIA_PREFIX . '[0-9]+_', '(\.meta|_preview.*\.png)$', 'name', SORT_ASC);
		foreach ($files as $file) {
			if (!preg_match('/^' . DOLISIRH_PWA_MEDIA_PREFIX . '(\d+)_/', $file['name'], $matches) || empty($entryIds[(int) $matches[1]])) {
				continue;
			}

			$url = DOL_URL_ROOT . '/document.php?modulepart=project_task&entity=' . ((int) $conf->entity) . '&file=' . urlencode($urlDir . '/' . $file['name']);
			if (image_format_supported($file['name']) >= 0) {
				$thumbName = getImageFileNameForSize($file['name'], '_mini');
				$thumbUrl  = dol_is_file($taskDir . '/' . $thumbName) ? DOL_URL_ROOT . '/document.php?modulepart=project_task&entity=' . ((int) $conf->entity) . '&file=' . urlencode($urlDir . '/' . $thumbName) : $url;
				$medias[(int) $matches[1]][] = ['type' => 'image', 'name' => $file['name'], 'url' => $url . '&attachment=0', 'thumb' => $thumbUrl];
			} elseif (preg_match('/\.(wav|mp3|ogg|m4a|webm)$/i', $file['name'])) {
				$medias[(int) $matches[1]][] = ['type' => 'audio', 'name' => $file['name'], 'url' => $url . '&attachment=0', 'thumb' => ''];
			} else {
				// A joined file is shown under its own name, without the prefix of the time entry
				$medias[(int) $matches[1]][] = ['type' => 'file', 'name' => substr($file['name'], strlen($matches[0])), 'url' => $url, 'thumb' => ''];
			}
		}
	}

	return $medias;
}

/**
 * Projects the user spent time on lately, for one-tap selection in the Pointer tab. The tasks of the HR project
 * stay apart from each other: each one is a kind of presence or absence.
 *
 * @param  DoliDB $db          Database handler
 * @param  int    $userId      User ID
 * @param  int    $hrProjectId HR project ID
 * @param  int    $limit       Maximum number of projects and HR tasks
 * @return array               List of projects, with their task for the HR project only (task_id 0 otherwise)
 */
function dolisirh_pwa_get_recent_projects(DoliDB $db, int $userId, int $hrProjectId, int $limit = 6): array
{
	$hrTaskId = 'CASE WHEN p.rowid = ' . $hrProjectId . ' THEN pt.rowid ELSE 0 END';

	$sql  = 'SELECT ' . $hrTaskId . ' as task_id, MAX(CASE WHEN p.rowid = ' . $hrProjectId . " THEN pt.label ELSE '' END) as task_label,";
	$sql .= ' p.rowid as project_id, p.ref as project_ref, p.title as project_title, MAX(et.rowid) as last_id';
	$sql .= ' FROM ' . MAIN_DB_PREFIX . 'element_time as et';
	$sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task as pt ON pt.rowid = et.fk_element';
	$sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet as p ON p.rowid = pt.fk_projet';
	$sql .= " WHERE et.elementtype = 'task'";
	$sql .= ' AND et.fk_user = ' . $userId;
	$sql .= ' AND p.entity IN (' . getEntity('project') . ')';
	$sql .= ' AND p.fk_statut = ' . Project::STATUS_VALIDATED;
	$sql .= ' AND (p.rowid <> ' . $hrProjectId . ' OR pt.fk_statut IS NULL OR pt.fk_statut < ' . Task::STATUS_CLOSED . ')';
	$sql .= ' GROUP BY ' . $hrTaskId . ', p.rowid, p.ref, p.title';
	$sql .= ' ORDER BY last_id DESC';
	$sql .= $db->plimit($limit);

	$projects = [];
	$resql    = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$projects[] = [
				'task_id'       => (int) $obj->task_id,
				'task_label'    => (string) $obj->task_label,
				'project_id'    => (int) $obj->project_id,
				'project_ref'   => (string) $obj->project_ref,
				'project_title' => (string) $obj->project_title,
				'is_hr'         => $hrProjectId > 0 && (int) $obj->project_id === $hrProjectId,
			];
		}
		$db->free($resql);
	}

	return $projects;
}

/**
 * Timezone of the clock times typed and read in the PWA: the one of the core pages, $conf->tzuserinputkey.
 *
 * The core reads and shows the hours of a time spent in the timezone of the server by default, in the timezone of the
 * user with MAIN_TZUSERINPUTKEY = tzuserrel (the one of the browser at login). The PWA follows it, so that a time
 * entry shows the same hour in the app and on the task.
 *
 * @param  Conf   $conf Dolibarr configuration
 * @return string       Timezone identifier, e.g. Europe/Paris
 */
function dolisirh_pwa_input_timezone(Conf $conf): string
{
	$timezone = (string) @date_default_timezone_get();
	if (in_array($conf->tzuserinputkey, ['tzuser', 'tzuserrel'], true) && !empty($_SESSION['dol_tz_string'])) {
		$timezone = (string) $_SESSION['dol_tz_string'];
	}

	try {
		new DateTimeZone($timezone);
	} catch (Exception $e) {
		$timezone = (string) @date_default_timezone_get();
	}

	return $timezone;
}

/**
 * Format seconds as HH:MM (e.g. 25200 -> 07:00).
 *
 * @param  int    $seconds Duration in seconds
 * @return string          Formatted HH:MM string
 */
function dolisirh_pwa_format_hm(int $seconds): string
{
	$sec  = max(0, $seconds);
	$mins = (int) round($sec / 60);
	$h    = (int) floor($mins / 60);
	$m    = $mins % 60;

	return sprintf('%02d:%02d', $h, $m);
}

/**
 * Parse a HH:MM string into seconds.
 *
 * @param  string $hm Duration string in HH:MM format
 * @return int        Duration in seconds
 */
function dolisirh_pwa_parse_hm_to_seconds(string $hm): int
{
	$parts = explode(':', trim($hm));
	if (count($parts) < 2) {
		return 0;
	}
	$h = max(0, (int) $parts[0]);
	$m = max(0, (int) $parts[1]);

	return ($h * 3600) + ($m * 60);
}

/**
 * Get the user's daily working schedule in seconds per ISO weekday (1 = Monday .. 7 = Sunday).
 *
 * Without working hours, every day expects 0, as on the timesheet that the payroll reads: no default schedule.
 *
 * @param  DoliDB $db     Database handler
 * @param  int    $userId User ID
 * @return array<int,int> Map of ISO weekday (1..7) => expected working seconds
 */
function dolisirh_pwa_get_user_schedule(DoliDB $db, int $userId): array
{
	$workingHoursObj = new Workinghours($db);
	$workingHours    = $workingHoursObj->fetchCurrentWorkingHours($userId, 'user');

	$dayKeys = [
		1 => 'workinghours_monday',
		2 => 'workinghours_tuesday',
		3 => 'workinghours_wednesday',
		4 => 'workinghours_thursday',
		5 => 'workinghours_friday',
		6 => 'workinghours_saturday',
		7 => 'workinghours_sunday',
	];

	$schedule = [];
	foreach ($dayKeys as $isoDay => $key) {
		$mins              = dolisirh_working_hours_of_day($workingHours, $key);
		$schedule[$isoDay] = max(0, $mins * 60);
	}

	return $schedule;
}

/**
 * Load daily time entries and summaries for a date range [startDate .. endDate].
 *
 * @param  DoliDB        $db              Database handler
 * @param  Translate     $langs           Translation object
 * @param  int           $userId          User ID
 * @param  string        $startDate       Start date (YYYY-MM-DD)
 * @param  string        $endDate         End date (YYYY-MM-DD)
 * @param  array<int,int> $schedule       User schedule per ISO weekday (seconds)
 * @param  int[]         $presenceTaskIds HR presence task IDs
 * @param  int[]         $absenceTaskIds  HR absence task IDs
 * @param  int           $hrProjectId     HR project ID
 * @return array                          Map of YYYY-MM-DD => day data
 */
function dolisirh_pwa_load_days_range(DoliDB $db, Translate $langs, int $userId, string $startDate, string $endDate, array $schedule, array $presenceTaskIds, array $absenceTaskIds, int $hrProjectId): array
{
	global $conf;

	$startParts = explode('-', $startDate);
	$endParts   = explode('-', $endDate);
	$startTs    = dol_mktime(0, 0, 0, (int) $startParts[1], (int) $startParts[2], (int) $startParts[0], 'tzserver');
	$endTs      = dol_mktime(0, 0, 0, (int) $endParts[1], (int) $endParts[2], (int) $endParts[0], 'tzserver');

	$days   = [];
	$cursor = $startTs;
	for ($i = 0; $cursor <= $endTs && $i < 95; $i++) {
		$dayKey          = date('Y-m-d', $cursor);
		$isoDay          = (int) date('N', $cursor);
		$isWeekEnd       = $isoDay >= 6;
		// num_public_holiday() reads its dates in GMT, and counts the week-end too: weekdays only
		$gmtDay          = dol_mktime(0, 0, 0, (int) date('m', $cursor), (int) date('d', $cursor), (int) date('Y', $cursor), 'gmt');
		$isPublicHoliday = !$isWeekEnd && num_public_holiday($gmtDay, $gmtDay + 86400) > 0;
		// Same rule as the timesheet document, which the payroll reads: the working hours of the weekday,
		// a public holiday is not removed from them but justified by the public holiday absence task.
		// Without that task, nothing could justify it: it is not expected.
		$expectedSec     = ($isPublicHoliday && !dolisirh_is_public_holiday_expected()) ? 0 : ($schedule[$isoDay] ?? 0);

		$dayName = dol_strtoupper(dol_substr(dol_print_date($cursor, '%a', 'tzserver', $langs), 0, 3));

		$days[$dayKey] = [
			'date'              => $dayKey,
			'iso_day'           => $isoDay,
			'day_name'          => $dayName,
			'dd'                => date('d', $cursor),
			'mm_yyyy'           => date('m/Y', $cursor),
			'dmy'               => date('d/m/Y', $cursor),
			'expected_sec'      => $expectedSec,
			'is_public_holiday' => $isPublicHoliday,
			'pres_sec'          => 0,
			'abs_sec'           => 0,
			'proj_sec'          => 0,
			'hr_entries'        => [],
			'proj_entries'      => [],
		];

		$cursor = dolisirh_add_days($cursor, 1);
	}

	$sql  = 'SELECT et.rowid, et.fk_element, et.element_date, et.element_datehour, et.element_date_withhour, et.element_duration, et.note,';
	$sql .= ' pt.ref as task_ref, pt.label as task_label, pt.fk_projet as project_id,';
	$sql .= ' p.ref as project_ref, p.title as project_title';
	$sql .= ' FROM ' . MAIN_DB_PREFIX . 'element_time as et';
	$sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task as pt ON pt.rowid = et.fk_element';
	$sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet as p ON p.rowid = pt.fk_projet';
	$sql .= " WHERE et.elementtype = 'task'";
	$sql .= ' AND et.fk_user = ' . (int) $userId;
	$sql .= " AND et.element_date >= '" . $db->escape($startDate) . "'";
	$sql .= " AND et.element_date <= '" . $db->escape($endDate) . " 23:59:59'";
	$sql .= ' ORDER BY et.element_date DESC, et.rowid DESC';

	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$dayKey    = dol_substr((string) $obj->element_date, 0, 10);
			$taskId    = (int) $obj->fk_element;
			$projectId = (int) $obj->project_id;
			$duration  = (int) $obj->element_duration;

			if ($duration <= 0 || !isset($days[$dayKey])) {
				continue;
			}

			// Entries saved with a start hour are shown as a time range, the others by their duration only.
			// The hours read in the timezone of the core pages, as they are typed.
			$startTs = !empty($obj->element_date_withhour) ? $db->jdate($obj->element_datehour) : 0;

			$entry = [
				'id'            => (int) $obj->rowid,
				'task_id'       => $taskId,
				'task_ref'      => (string) $obj->task_ref,
				'task_label'    => (string) $obj->task_label,
				'project_id'    => $projectId,
				'project_ref'   => (string) $obj->project_ref,
				'project_title' => (string) $obj->project_title,
				'duration'      => $duration,
				'duration_hm'   => dolisirh_pwa_format_hm($duration),
				'start_hm'      => $startTs > 0 ? dol_print_date($startTs, '%H:%M', $conf->tzuserinputkey) : '',
				'end_hm'        => $startTs > 0 ? dol_print_date($startTs + $duration, '%H:%M', $conf->tzuserinputkey) : '',
				'is_hr'         => $hrProjectId > 0 && $projectId === $hrProjectId,
				'is_default'    => dolisirh_pwa_is_default_task((string) $obj->task_label),
				'note'          => trim((string) $obj->note),
				'date'          => $dayKey,
				'dmy'           => $days[$dayKey]['dmy'],
				'task_url'      => DOL_URL_ROOT . '/projet/tasks/time.php?id=' . $taskId,
				'project_url'   => DOL_URL_ROOT . '/projet/card.php?id=' . $projectId,
			];

			if (in_array($taskId, $absenceTaskIds, true)) {
				$days[$dayKey]['abs_sec']               += $duration;
				$days[$dayKey]['hr_entries'][$taskId][]  = $entry;
			} elseif (in_array($taskId, $presenceTaskIds, true) || ($hrProjectId > 0 && $projectId === $hrProjectId)) {
				$days[$dayKey]['pres_sec']              += $duration;
				$days[$dayKey]['hr_entries'][$taskId][]  = $entry;
			} else {
				$days[$dayKey]['proj_sec']     += $duration;
				$days[$dayKey]['proj_entries'][] = $entry;
			}
		}
		$db->free($resql);
	}

	return $days;
}

/**
 * Compute the Monday..Friday week dates containing $dateStr.
 *
 * @param  string   $dateStr Date in YYYY-MM-DD format
 * @return string[]          Array of 5 YYYY-MM-DD strings (Monday to Friday)
 */
function dolisirh_pwa_get_week_dates(string $dateStr): array
{
	$parts  = explode('-', $dateStr);
	$ts     = dol_mktime(0, 0, 0, (int) $parts[1], (int) $parts[2], (int) $parts[0], 'tzserver');
	$isoDay = (int) date('N', $ts);

	// If Saturday (6) or Sunday (7), show the Monday..Friday of that same ISO week
	$mondayTs = dolisirh_add_days($ts, 1 - $isoDay);

	$weekDates = [];
	for ($i = 0; $i < 5; $i++) {
		$dayTs       = dolisirh_add_days($mondayTs, $i);
		$weekDates[] = date('Y-m-d', $dayTs);
	}

	return $weekDates;
}

/**
 * Build the complete state payload for the DoliSIRH PWA UI.
 *
 * @param  DoliDB    $db              Database handler
 * @param  Translate $langs           Translation object
 * @param  User      $user            User the app clocks for: the logged in user or the employee they clock for
 * @param  string    $selectedDateStr Selected date (YYYY-MM-DD)
 * @param  string    $calMonthStr     Selected calendar month (YYYY-MM)
 * @return array                      Full state array for JSON / initial render
 */
function dolisirh_pwa_get_state(DoliDB $db, Translate $langs, User $user, string $selectedDateStr = '', string $calMonthStr = ''): array
{
	global $conf;

	// Today in the timezone of the clock times, as the clock of the app
	$todayStr = dol_print_date(dol_now(), 'dayrfc', $conf->tzuserinputkey);

	if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDateStr)) {
		$selectedDateStr = $todayStr;
	}

	// A weekend day stays selected: time worked on a Saturday must not be saved on the Friday
	$selParts = explode('-', $selectedDateStr);

	if (!preg_match('/^\d{4}-\d{2}$/', $calMonthStr)) {
		$calMonthStr = $selParts[0] . '-' . $selParts[1];
	}

	$hrProjectId   = getDolGlobalInt('DOLISIRH_HR_PROJECT');
	$hrProjectData = null;
	if ($hrProjectId > 0) {
		$hrProject = new Project($db);
		if ($hrProject->fetch($hrProjectId) > 0) {
			$hrProjectData = [
				'id'    => (int) $hrProject->id,
				'ref'   => (string) $hrProject->ref,
				'title' => (string) $hrProject->title,
				'url'   => DOL_URL_ROOT . '/projet/tasks.php?id=' . (int) $hrProject->id,
			];
		}
	}

	$hrTasksByType   = timesheet_get_hr_project_tasks_by_type($hrProjectId);
	$presenceTaskIds = [];
	$absenceTaskIds  = [];
	$presenceTasks   = [];
	$absenceTasks    = [];

	foreach ($hrTasksByType['work_time'] as $t) {
		$presenceTaskIds[] = (int) $t->id;
		$presenceTasks[]   = [
			'id'    => (int) $t->id,
			'ref'   => (string) $t->ref,
			'label' => (string) $t->label,
			'url'   => DOL_URL_ROOT . '/projet/tasks/time.php?id=' . (int) $t->id,
		];
	}
	foreach ($hrTasksByType['no_work_time'] as $t) {
		$absenceTaskIds[] = (int) $t->id;
		$absenceTasks[]   = [
			'id'    => (int) $t->id,
			'ref'   => (string) $t->ref,
			'label' => (string) $t->label,
			'url'   => DOL_URL_ROOT . '/projet/tasks/time.php?id=' . (int) $t->id,
		];
	}

	$schedule  = dolisirh_pwa_get_user_schedule($db, (int) $user->id);
	$weekDates = dolisirh_pwa_get_week_dates($selectedDateStr);

	// Selected date's month bounds
	$selMonthFirstTs = dol_mktime(0, 0, 0, (int) $selParts[1], 1, (int) $selParts[0], 'tzserver');
	$selDaysInMonth  = (int) date('t', $selMonthFirstTs);
	$selMonthStart   = sprintf('%04d-%02d-01', (int) $selParts[0], (int) $selParts[1]);
	$selMonthEnd     = sprintf('%04d-%02d-%02d', (int) $selParts[0], (int) $selParts[1], $selDaysInMonth);

	// Calendar month bounds
	$calParts        = explode('-', $calMonthStr);
	$calMonthFirstTs = dol_mktime(0, 0, 0, (int) $calParts[1], 1, (int) $calParts[0], 'tzserver');
	$calDaysInMonth  = (int) date('t', $calMonthFirstTs);
	$calMonthStart   = sprintf('%04d-%02d-01', (int) $calParts[0], (int) $calParts[1]);
	$calMonthEnd     = sprintf('%04d-%02d-%02d', (int) $calParts[0], (int) $calParts[1], $calDaysInMonth);

	// Load union of week range + selected month range
	$rangeStart = min($weekDates[0], $selMonthStart, $calMonthStart);
	$rangeEnd   = max($weekDates[4], $selMonthEnd, $calMonthEnd);

	$allDays = dolisirh_pwa_load_days_range($db, $langs, (int) $user->id, $rangeStart, $rangeEnd, $schedule, $presenceTaskIds, $absenceTaskIds, $hrProjectId);

	// Compute selected month summary
	$selMonthExpectedSec = 0;
	$selMonthLoggedHrSec = 0;
	foreach ($allDays as $dKey => $dVal) {
		if ($dKey >= $selMonthStart && $dKey <= $selMonthEnd) {
			$selMonthExpectedSec += $dVal['expected_sec'];
			$selMonthLoggedHrSec += ($dVal['pres_sec'] + $dVal['abs_sec']);
		}
	}

	// Compute calendar month summary + days list
	$calMonthExpectedSec = 0;
	$calMonthLoggedHrSec = 0;
	$calMonthDays        = [];
	foreach ($allDays as $dKey => $dVal) {
		if ($dKey >= $calMonthStart && $dKey <= $calMonthEnd) {
			$calMonthExpectedSec  += $dVal['expected_sec'];
			$calMonthLoggedHrSec  += ($dVal['pres_sec'] + $dVal['abs_sec']);
			$calMonthDays[$dKey]   = $dVal;
		}
	}

	$weekDays = [];
	foreach ($weekDates as $wDate) {
		if (isset($allDays[$wDate])) {
			$weekDays[] = $allDays[$wDate];
		}
	}

	// Every entry of the selected day, HR and projects together, in clock order for the Pointer tab
	$selectedDay = $allDays[$selectedDateStr] ?? null;
	if ($selectedDay !== null) {
		$dayEntries = $selectedDay['proj_entries'];
		foreach ($selectedDay['hr_entries'] as $taskEntries) {
			$dayEntries = array_merge($dayEntries, $taskEntries);
		}

		$entriesMedias = dolisirh_pwa_get_entries_medias($conf, $dayEntries);
		foreach ($dayEntries as $index => $dayEntry) {
			$dayEntries[$index]['medias'] = $entriesMedias[$dayEntry['id']] ?? [];
		}

		usort($dayEntries, function (array $a, array $b): int {
			$aStart = $a['start_hm'] !== '' ? $a['start_hm'] : '99:99';
			$bStart = $b['start_hm'] !== '' ? $b['start_hm'] : '99:99';
			return [$aStart, $a['id']] <=> [$bStart, $b['id']];
		});
		$selectedDay['entries'] = $dayEntries;
	}

	// One-tap choices: HR presence first, then the projects the user spent time on lately
	$quickPicks     = [];
	$presenceTaskId = 0;
	if (!empty($presenceTasks) && $hrProjectData !== null) {
		$presenceTaskId = $presenceTasks[0]['id'];
		$quickPicks[]   = [
			'task_id'       => $presenceTaskId,
			'task_label'    => $presenceTasks[0]['label'],
			'project_id'    => $hrProjectData['id'],
			'project_ref'   => $hrProjectData['ref'],
			'project_title' => $hrProjectData['title'],
			'is_hr'         => true,
		];
	}
	foreach (dolisirh_pwa_get_recent_projects($db, (int) $user->id, $hrProjectId) as $recentProject) {
		if (!$recentProject['is_hr'] || $recentProject['task_id'] !== $presenceTaskId) {
			$quickPicks[] = $recentProject;
		}
	}

	// Load open projects (excluding HR project) with planned & effective workload
	$projects = [];
	$sqlProj  = 'SELECT p.rowid, p.entity, p.ref, p.title,';
	$sqlProj .= ' COALESCE(SUM(pt.planned_workload), 0) as planned_workload,';
	$sqlProj .= ' COALESCE(SUM(pt.duration_effective), 0) as duration_effective';
	$sqlProj .= ' FROM ' . MAIN_DB_PREFIX . 'projet as p';
	$sqlProj .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'projet_task as pt ON pt.fk_projet = p.rowid';
	$sqlProj .= ' WHERE p.entity IN (' . getEntity('project') . ')';
	$sqlProj .= ' AND p.fk_statut = 1';
	if ($hrProjectId > 0) {
		$sqlProj .= ' AND p.rowid <> ' . (int) $hrProjectId;
	}
	$sqlProj .= ' GROUP BY p.rowid, p.entity, p.ref, p.title';
	$sqlProj .= ' ORDER BY p.ref DESC';

	$resProj = $db->query($sqlProj);
	if ($resProj) {
		while ($objP = $db->fetch_object($resProj)) {
			$pid        = (int) $objP->rowid;
			$plannedSec = (int) $objP->planned_workload;
			$spentSec   = (int) $objP->duration_effective;
			$projects[] = [
				'id'                 => $pid,
				'ref'                => (string) $objP->ref,
				'title'              => (string) $objP->title,
				'planned_workload'   => $plannedSec,
				'duration_effective' => $spentSec,
				'planned_hm'         => $plannedSec > 0 ? dolisirh_pwa_format_hm($plannedSec) : '-',
				'spent_hm'           => dolisirh_pwa_format_hm($spentSec),
				'url'                => DOL_URL_ROOT . '/projet/card.php?id=' . $pid,
				'photo'              => dolisirh_pwa_project_photo($conf, (int) $objP->entity, (string) $objP->ref),
			];
		}
		$db->free($resProj);
	}

	// The "Divers" project takes the time clocked without choosing a project: first of the list.
	// Before it is created, only its title is known
	$miscProjectData = ['id' => 0, 'ref' => '', 'title' => $langs->transnoentities('PwaMiscProjectTitle'), 'photo' => ''];
	$miscProject     = dolisirh_pwa_fetch_misc_project($db);
	if ($miscProject !== null) {
		$miscIndex       = array_search((int) $miscProject->id, array_column($projects, 'id'), true);
		$miscProjectData = $miscIndex !== false ? $projects[$miscIndex] : [
			// A draft project is not in the list of the open projects, but takes time as the HR project does
			'id'    => (int) $miscProject->id,
			'ref'   => (string) $miscProject->ref,
			'title' => (string) $miscProject->title,
			'url'   => DOL_URL_ROOT . '/projet/card.php?id=' . (int) $miscProject->id,
			'photo' => dolisirh_pwa_project_photo($conf, (int) $miscProject->entity, (string) $miscProject->ref),
		];
		if ($miscIndex !== false) {
			array_splice($projects, $miscIndex, 1);
		}
		array_unshift($projects, $miscProjectData);
	}

	return [
		// Person the state is about: the logged in user, or the employee they clock for
		'user'          => [
			'id'   => (int) $user->id,
			'name' => $user->getFullName($langs),
		],
		'misc_project'  => $miscProjectData,
		'today'         => $todayStr,
		// The app follows the clock of this timezone: current time, today, time elapsed of a running entry
		'clock'         => [
			'timezone' => dolisirh_pwa_input_timezone($conf),
			'key'      => (string) $conf->tzuserinputkey,
		],
		'selected_date' => $selectedDateStr,
		'selected_day'  => $selectedDay,
		'running'       => dolisirh_pwa_get_running($db, $conf, $user),
		'quick_picks'   => $quickPicks,
		'week_days'     => $weekDays,
		// Without working hours the expected time is 0: the page says so
		'has_working_hours' => array_sum($schedule) > 0,
		'hr_project'    => $hrProjectData,
		'hr_tasks'      => [
			'presence'          => $presenceTasks,
			'absence'           => $absenceTasks,
			// A public holiday is justified by this absence task, as on the timesheet document
			'public_holiday_id' => in_array(getDolGlobalInt('DOLISIRH_PUBLIC_HOLIDAY_TASK'), $absenceTaskIds, true) ? getDolGlobalInt('DOLISIRH_PUBLIC_HOLIDAY_TASK') : 0,
		],
		'sel_month'     => [
			'ym'              => $selParts[0] . '-' . $selParts[1],
			'label'           => dol_ucfirst(dol_print_date($selMonthFirstTs, '%B %Y', 'tzserver', $langs)),
			'expected_sec'    => $selMonthExpectedSec,
			'logged_hr_sec'   => $selMonthLoggedHrSec,
			'expected_hm'     => dolisirh_pwa_format_hm($selMonthExpectedSec),
			'logged_hr_hm'    => dolisirh_pwa_format_hm($selMonthLoggedHrSec),
		],
		'cal_month'     => [
			'ym'              => $calMonthStr,
			'year'            => (int) $calParts[0],
			'month'           => (int) $calParts[1],
			'label'           => dol_ucfirst(dol_print_date($calMonthFirstTs, '%B %Y', 'tzserver', $langs)),
			'expected_sec'    => $calMonthExpectedSec,
			'logged_hr_sec'   => $calMonthLoggedHrSec,
			'expected_hm'     => dolisirh_pwa_format_hm($calMonthExpectedSec),
			'logged_hr_hm'    => dolisirh_pwa_format_hm($calMonthLoggedHrSec),
			'days'            => $calMonthDays,
		],
		'projects'      => $projects,
	];
}

/**
 * Ensure the user is assigned as contributor on the project and task, as the browser extension does.
 *
 * @param  DoliDB $db        Database handler
 * @param  User   $user      Current user
 * @param  int    $projectId Project ID
 * @param  int    $taskId    Task ID
 * @return void
 */
function dolisirh_pwa_ensure_contributor(DoliDB $db, User $user, int $projectId, int $taskId): void
{
	if ($projectId > 0) {
		$project = new Project($db);
		if ($project->fetch($projectId) > 0) {
			$project->add_contact($user->id, 'PROJECTCONTRIBUTOR', 'internal');
		}
	}
	if ($taskId > 0) {
		$task = new Task($db);
		if ($task->fetch($taskId) > 0) {
			$task->add_contact($user->id, 'TASKCONTRIBUTOR', 'internal');
		}
	}
}

/**
 * Default task of a project, which takes all the time clocked on it: SPJ_<project title>, created when missing.
 * A project renamed since keeps the one it has.
 *
 * @param  DoliDB  $db      Database handler
 * @param  User    $user    Current user
 * @param  Project $project Project, loaded
 * @return int              Task ID, 0 on failure
 */
function dolisirh_pwa_get_default_task(DoliDB $db, User $user, Project $project): int
{
	$expectedLabel = dol_substr(DOLISIRH_PWA_DEFAULT_TASK_PREFIX . trim((string) $project->title), 0, 255);

	$db->begin();

	// The project is locked: two users starting on it at once must not create the task twice
	$resLock = $db->query('SELECT rowid FROM ' . MAIN_DB_PREFIX . 'projet WHERE rowid = ' . (int) $project->id . ' FOR UPDATE');

	$sql  = 'SELECT rowid, label, fk_statut FROM ' . MAIN_DB_PREFIX . 'projet_task';
	$sql .= ' WHERE fk_projet = ' . (int) $project->id . " AND label LIKE 'SPJ%'";
	$sql .= ' ORDER BY rowid ASC';

	$resql = $resLock ? $db->query($sql) : false;
	if (!$resql) {
		$db->rollback();
		return 0;
	}

	// An open task before a closed one, then the exact label, then the oldest
	$taskId   = 0;
	$bestRank = 0;
	while ($obj = $db->fetch_object($resql)) {
		if (!dolisirh_pwa_is_default_task((string) $obj->label)) {
			continue;
		}
		$isOpen  = (int) $obj->fk_statut < Task::STATUS_CLOSED;
		$isExact = dol_strtolower(trim((string) $obj->label)) === dol_strtolower($expectedLabel);
		$rank    = 1 + ($isExact ? 1 : 0) + ($isOpen ? 2 : 0);
		if ($rank > $bestRank) {
			$bestRank = $rank;
			$taskId   = (int) $obj->rowid;
		}
	}
	$db->free($resql);

	if ($taskId > 0) {
		$db->commit();
		return $taskId;
	}

	$task             = new Task($db);
	$task->fk_project = (int) $project->id;
	$task->ref        = 'TK' . date('ym') . '-0001';
	$task->label      = $expectedLabel;
	$task->date_c     = dol_now();
	$task->date_start = dol_now();
	$task->status     = Task::STATUS_VALIDATED;

	$taskRefClass = getDolGlobalString('PROJECT_TASK_ADDON', 'mod_task_simple');
	if (is_readable(DOL_DOCUMENT_ROOT . '/core/modules/project/task/' . $taskRefClass . '.php')) {
		require_once DOL_DOCUMENT_ROOT . '/core/modules/project/task/' . $taskRefClass . '.php';
		// The numbering mask may read the third party of the project
		$project->fetch_thirdparty();
		$modTask   = new $taskRefClass();
		$task->ref = $modTask->getNextValue($project->thirdparty, $task);
	}

	if ($task->create($user) <= 0) {
		dol_syslog(__FUNCTION__ . ' ' . $task->errorsToString(), LOG_ERR);
		$db->rollback();
		return 0;
	}

	$db->commit();

	return (int) $task->id;
}
