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
 * \file    view/frontend/pwa_timespent.php
 * \ingroup dolisirh
 * \brief   Mobile PWA page for DoliSIRH time tracking (Semaine RH, Projet avec médias, Mensuel)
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
require_once __DIR__ . '/../../lib/dolisirh_pwa.lib.php';
require_once __DIR__ . '/../../lib/dolisirh_pwa_nav.lib.php';

/** @var Conf $conf */
/** @var DoliDB $db */
/** @var HookManager $hookmanager */
/** @var Translate $langs */
/** @var User $user */

saturne_load_langs(['projects', 'trips', 'users', 'dolisirh@dolisirh', 'saturne@saturne', 'medias@saturne']);

$action        = GETPOST('action', 'aZ09');
$subaction     = GETPOST('subaction', 'aZ09');
$selectedDate  = GETPOST('date', 'alphanohtml');
$calMonth      = GETPOST('cal_month', 'alphanohtml');

$hookmanager->initHooks(['dolisirhpwatimespent']);

// Security check: the installed app opens here, without the clocking its first page is the expense receipts one
if (!dolisirh_pwa_time_allowed($user) && dolisirh_pwa_expense_allowed($user)) {
	header('Location: ' . dol_buildpath('/dolisirh/view/frontend/pwa_expensereport.php', 1));
	exit;
}
saturne_check_access(dolisirh_pwa_time_allowed($user));

// Isolate the medias picked before the time entry is saved, per user session
$uploadTokenContext = 'dolisirh_pwa_timespent_' . (int) $user->id;
$uploadToken        = saturne_get_upload_token($uploadTokenContext);
$subDir             = dolisirh_pwa_temp_sub_dir($uploadToken);

/*
 * Actions
 */

$parameters = [];
$reshook    = $hookmanager->executeHooks('doActions', $parameters, $user, $action);
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook)) {
	require_once __DIR__ . '/../../core/tpl/frontend/dolisirh_pwa_timespent_actions_frontend.tpl.php';
}

/*
 * View
 */

// The manifest link comes from hookSetManifest, printed before the page head: a second one here was never read
$title = $langs->trans('PwaTimeTitle');

$conf->dol_hide_topmenu  = 1;
$conf->dol_hide_leftmenu = 1;

saturne_header(0, '', $title, '', '', 0, 0, [], [], '', 'template-pwa dolisirh-pwa-body');

dolisirh_pwa_purge_temp_dirs($conf, $uploadToken);

$initialState = dolisirh_pwa_get_state($db, $langs, $user, $selectedDate, $calMonth);

// A manager clocks for the people of their team too, as they enter their expense reports
$team = [
	'me'      => ['id' => (int) $user->id, 'name' => $user->getFullName($langs), 'photo' => dolisirh_pwa_user_photo($user)],
	'members' => dolisirh_pwa_get_team($db, $langs, $user),
];

// Same right as the working hours card for one's own working hours
$canEditWorkingHours = $user->admin || $user->hasRight('dolisirh', 'workinghours', 'everyone') || $user->hasRight('dolisirh', 'workinghours', 'myworkinghours');

// One-tap durations of the stop panel, in minutes: they set the end from the start
$durationChips = [];
foreach ([15, 30, 60, 120, 210, 420] as $minutes) {
	$durationChips[$minutes] = $minutes < 60 ? $minutes . ' min' : intdiv($minutes, 60) . ' h' . ($minutes % 60 ? ' ' . sprintf('%02d', $minutes % 60) : '');
}

$labels = [
	'started'        => $langs->transnoentities('PwaClockStarted', '%s'),
	'since'          => $langs->transnoentities('PwaClockSince', '%s'),
	'startedOn'      => $langs->transnoentities('PwaClockStartedOn', '%s'),
	'stop'           => $langs->transnoentities('PwaClockStop'),
	'validate'       => $langs->transnoentities('PwaClockValidate'),
	'cancel'         => $langs->transnoentities('PwaClockCancel'),
	'cancelTitle'    => $langs->transnoentities('PwaClockCancelTitle'),
	'cancelText'     => $langs->transnoentities('PwaClockCancelText'),
	'cancelOk'       => $langs->transnoentities('PwaClockCancelOk'),
	'cancelled'      => $langs->transnoentities('PwaClockCancelled'),
	'save'           => $langs->transnoentities('Save'),
	'saved'          => $langs->transnoentities('PwaClockSaved'),
	'mediasSaved'    => $langs->transnoentities('PwaClockMediasSaved', '%s'),
	'deleted'        => $langs->transnoentities('PwaClockDeleted'),
	'deleteTitle'    => $langs->transnoentities('PwaClockDeleteTitle'),
	'deleteText'     => $langs->transnoentities('PwaClockDeleteText'),
	'deleteOk'       => $langs->transnoentities('Delete'),
	'dayEntries'     => $langs->transnoentities('PwaClockDayEntries', '%s'),
	'noEntry'        => $langs->transnoentities('PwaClockNoEntry'),
	'total'          => $langs->transnoentities('Total'),
	'noProject'      => $langs->transnoentities('PwaNoProjectFound'),
	'pickProject'    => $langs->transnoentities('PwaPickProject'),
	'playVoice'      => $langs->transnoentities('PwaClockPlayVoice'),
	'networkError'   => $langs->transnoentities('PwaNetworkError'),
	'error'          => $langs->transnoentities('Error'),
	'presence'       => $langs->transnoentities('PwaClockPresence'),
	'absence'        => $langs->transnoentities('PwaClockAbsence'),
	'overlap'        => $langs->transnoentities('PwaClockOverlap', '%s'),
	'startAction'    => $langs->transnoentities('PwaClockStartAction'),
	'startFor'       => $langs->transnoentities('PwaClockStartFor', '%s'),
	'forMe'          => $langs->transnoentities('PwaClockForMe'),
	'forCaption'     => $langs->transnoentities('PwaClockFor'),
	'forOther'       => $langs->transnoentities('PwaClockForOther'),
	'me'             => $langs->transnoentities('PwaMe'),
	'noPerson'       => $langs->transnoentities('PwaNoPersonFound'),
	'miscDefault'    => $langs->transnoentities('PwaMiscProjectDefault'),
];

$pwaPage = 'timespent';
require_once __DIR__ . '/../../core/tpl/frontend/dolisirh_pwa_header.tpl.php';
?>

<?php // The day states and the legend take the time spent colors of the module setup, as the days band of the timesheet ?>
<main class="dolisirh-pwa-main ts-card" id="dolisirh-pwa-app" data-ajax-url="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>" style="<?php echo dol_escape_htmltag(dolisirh_time_spent_color_vars()); ?>">
	<input type="hidden" name="token" id="dolisirh-pwa-token" value="<?php echo newToken(); ?>">

	<?php
	// "Install the application" banner, absent with a Saturne older than the template
	$saturnePwaInstallTpl = dol_buildpath('/saturne/core/tpl/frontend/saturne_pwa_install.tpl.php');
	if (file_exists($saturnePwaInstallTpl)) {
		require_once $saturnePwaInstallTpl;
	}
	?>

	<?php if (!empty($team['members'])) : ?>
		<!-- A manager clocks for the people of their team: every tab is then about the person chosen, shown in amber -->
		<div id="pwa-team-bar" class="ts-team-bar">
			<button type="button" id="pwa-team-pick" class="ts-team-pick" aria-haspopup="dialog" aria-labelledby="pwa-team-pick-caption pwa-team-pick-name">
				<span id="pwa-team-pick-photo" class="ts-team-pick__photo" aria-hidden="true"></span>
				<span class="ts-team-pick__text">
					<span id="pwa-team-pick-caption" class="ts-team-pick__caption"><?php echo $langs->trans('PwaClockFor'); ?></span>
					<span id="pwa-team-pick-name" class="ts-team-pick__name"><?php echo $langs->trans('PwaClockForMe'); ?></span>
				</span>
				<i class="fas fa-chevron-down" aria-hidden="true"></i>
			</button>
			<button type="button" id="pwa-team-reset" class="ts-team-reset" hidden><?php echo $langs->trans('PwaClockBackToMe'); ?></button>
		</div>
	<?php endif; ?>

	<!-- Status Toast Message -->
	<div id="pwa-status-msg" class="ts-msg" hidden></div>

	<?php // Without working hours the expected time is 0, as on the timesheet: said once, with the way out. About oneself only ?>
	<div id="pwa-no-working-hours" class="wpeo-notice notice-warning"<?php echo empty($initialState['has_working_hours']) ? '' : ' hidden'; ?>>
		<div class="notice-content">
			<div class="notice-title"><?php echo $langs->trans('PwaNoWorkingHoursTitle'); ?></div>
			<div class="notice-subtitle">
				<?php echo $langs->trans('PwaNoWorkingHours'); ?>
				<?php if ($canEditWorkingHours) : ?>
					<a href="<?php echo dol_escape_htmltag(dol_buildpath('/dolisirh/view/workinghours_card.php', 1) . '?id=' . (int) $user->id); ?>" target="_blank"><?php echo $langs->trans('PwaNoWorkingHoursEdit'); ?></a>
				<?php else : ?>
					<?php echo $langs->trans('PwaNoWorkingHoursAsk'); ?>
				<?php endif; ?>
			</div>
		</div>
	</div>

	<!-- HR Project Info & Monthly Summary (Semaine mode) -->
	<div id="pwa-hr-top-bars">
		<div id="pwa-hr-project-bar" class="ts-hr-project-bar"></div>
		<div id="pwa-hr-month-bar" class="ts-hr-summary-bar">
			<span id="pwa-hr-month-label" class="ts-hr-summary-bar__label"></span>
			<strong id="pwa-hr-month-values" class="ts-hr-summary-bar__values"></strong>
		</div>
	</div>

	<!-- Interactive 5-Day Week Selector (Semaine & Projet modes) -->
	<div id="pwa-week-bar" class="ts-week-bar">
		<button type="button" id="pwa-week-prev" class="ts-week-nav" title="<?php echo dol_escape_htmltag($langs->trans('Previous')); ?>">&lsaquo;</button>
		<div id="pwa-week-days" class="ts-week-days"></div>
		<button type="button" id="pwa-week-next" class="ts-week-nav" title="<?php echo dol_escape_htmltag($langs->trans('Next')); ?>">&rsaquo;</button>
	</div>

	<!-- TAB 1: SEMAINE (HR Presence & Absence) -->
	<section id="pwa-view-week" class="ts-tab-panel">
		<div id="pwa-hr-task-sections" class="ts-hr-task-sections"></div>
	</section>

	<!-- TAB 2: POINTER — started with a project and a start time, stopped with an end time, a comment and medias -->
	<section id="pwa-view-project" class="ts-tab-panel" hidden>
		<!-- Time entry started and not stopped yet: while it runs, its card takes the place of the start panel -->
		<div id="pwa-running" class="ts-running" hidden>
			<div class="ts-running__title"><?php echo $langs->trans('PwaClockRunningTitle'); ?></div>
			<div id="pwa-running-list" class="ts-running__list"></div>
		</div>

		<div id="pwa-start-panel" class="ts-start">
			<!-- One-tap choices: HR presence and the latest projects of the user -->
			<div class="ts-field" id="pwa-quick-field" hidden>
				<label><?php echo $langs->trans('PwaQuickProjects'); ?></label>
				<div id="pwa-quick-picks" class="ts-quick-picks"></div>
			</div>

			<!-- Project: one button opening the full screen picker, made for the finger. Its default task takes the time -->
			<div class="ts-field">
				<label id="pwa-project-pick-caption"><?php echo $langs->trans('Project'); ?></label>
				<button type="button" id="pwa-project-pick" class="ts-project-pick" aria-haspopup="dialog" aria-labelledby="pwa-project-pick-caption pwa-project-pick-label">
					<span id="pwa-project-pick-photo" class="ts-project-pick__photo" hidden></span>
					<span class="ts-project-pick__text">
						<span id="pwa-project-pick-label" class="ts-project-pick__label"><?php echo $langs->trans('PwaPickProject'); ?></span>
						<span id="pwa-project-pick-context" class="ts-project-pick__context" hidden></span>
					</span>
					<i class="fas fa-chevron-right" aria-hidden="true"></i>
				</button>
			</div>

			<!-- Start time: now by default, following the clock until it is typed -->
			<div class="ts-clock" id="pwa-clock">
				<div class="ts-clock__range ts-clock__range--start">
					<div class="ts-clock__field">
						<label for="pwa-proj-start"><?php echo $langs->trans('PwaClockStart'); ?></label>
						<input type="time" id="pwa-proj-start" step="60" required>
					</div>
					<div class="ts-clock__field">
						<label for="pwa-proj-date"><?php echo $langs->trans('Date'); ?></label>
						<input type="date" id="pwa-proj-date">
					</div>
				</div>
			</div>

			<button type="button" id="pwa-btn-start" class="ts-btn-clock" disabled>
				<i class="fas fa-play"></i>
				<span id="pwa-btn-start-label"><?php echo $langs->trans('PwaClockStartAction'); ?></span>
			</button>
		</div>

		<!-- Stop: end time, then the comment, photos, files and voice notes of the time entry -->
		<div id="pwa-stop-panel" class="ts-stop" hidden>
			<div class="ts-stop__head">
				<button type="button" id="pwa-btn-stop-back" class="ts-btn-icon" title="<?php echo dol_escape_htmltag($langs->trans('Back')); ?>"><i class="fas fa-arrow-left"></i></button>
				<div class="ts-stop__heading">
					<span class="ts-stop__title"><?php echo $langs->trans('PwaClockStopTitle'); ?></span>
					<span id="pwa-stop-task" class="ts-stop__task"></span>
				</div>
			</div>

			<div class="ts-clock">
				<div class="ts-clock__range">
					<div class="ts-clock__field">
						<span class="ts-clock__label"><?php echo $langs->trans('PwaClockStart'); ?></span>
						<span id="pwa-stop-start" class="ts-clock__value"></span>
						<span id="pwa-stop-start-day" class="ts-clock__hint" hidden></span>
					</div>
					<span class="ts-clock__arrow" aria-hidden="true"><i class="fas fa-long-arrow-alt-right"></i></span>
					<div class="ts-clock__field">
						<label for="pwa-proj-end"><?php echo $langs->trans('PwaClockEnd'); ?></label>
						<input type="time" id="pwa-proj-end" step="60" required>
					</div>
				</div>
				<div class="ts-clock__chips" role="group" aria-label="<?php echo dol_escape_htmltag($langs->trans('Duration')); ?>">
					<?php foreach ($durationChips as $minutes => $chipLabel) : ?>
						<button type="button" class="ts-chip" data-duration="<?php echo (int) $minutes; ?>"><?php echo dol_escape_htmltag($chipLabel); ?></button>
					<?php endforeach; ?>
				</div>
				<div class="ts-clock__total">
					<?php echo $langs->trans('Duration'); ?> <b id="pwa-stop-duration">-</b>
					<span id="pwa-proj-overnight" class="ts-clock__hint" hidden><?php echo $langs->trans('PwaClockOvernight'); ?></span>
				</div>
				<div id="pwa-clock-overlap" class="ts-clock__overlap" hidden></div>
			</div>

			<div class="ts-field">
				<label for="pwa-proj-note"><?php echo $langs->trans('PwaComment'); ?> <span class="ts-optional">(<?php echo $langs->trans('PwaOptional'); ?>)</span></label>
				<textarea id="pwa-proj-note" rows="2" placeholder="<?php echo dol_escape_htmltag($langs->trans('PwaNotePlaceholder')); ?>"></textarea>
			</div>

			<!-- Saturne media block: photos, files and voice notes, attached to the time entry once saved -->
			<div class="ts-field ts-media-field">
				<div class="ts-field-header">
					<label><i class="fas fa-paperclip"></i> <?php echo $langs->trans('Medias'); ?> <span class="ts-optional">(<?php echo $langs->trans('PwaOptional'); ?>)</span></label>
				</div>
				<div id="pwa-proj-media-wrapper" class="dolisirh-pwa-media-block">
					<?php print dolisirh_pwa_media_block($subDir); ?>
				</div>
			</div>

			<button type="button" id="pwa-btn-save-proj" class="ts-btn-clock" disabled>
				<i class="fas fa-check"></i>
				<span id="pwa-btn-save-proj-label"><?php echo $langs->trans('PwaClockValidate'); ?></span>
			</button>
		</div>

		<!-- Entries of the selected day, in clock order -->
		<div id="pwa-proj-history" class="ts-proj-history"></div>
	</section>

	<!-- TAB 3: MENSUEL (Monthly Calendar) -->
	<section id="pwa-view-monthly" class="ts-tab-panel" hidden>
		<div class="ts-cal-header">
			<button type="button" id="pwa-cal-prev" class="ts-btn-icon" title="<?php echo dol_escape_htmltag($langs->trans('Previous')); ?>">&lsaquo;</button>
			<div class="ts-cal-title-wrap">
				<span id="pwa-cal-month-label" class="ts-cal-month-label"></span>
				<span id="pwa-cal-month-summary" class="ts-cal-month-summary"></span>
			</div>
			<button type="button" id="pwa-cal-next" class="ts-btn-icon" title="<?php echo dol_escape_htmltag($langs->trans('Next')); ?>">&rsaquo;</button>
		</div>
		<div class="ts-cal-legend">
			<span class="ts-cal-legend-item"><i class="ts-dot is-ok"></i> OK</span>
			<span class="ts-cal-legend-item"><i class="ts-dot is-over"></i> +</span>
			<span class="ts-cal-legend-item"><i class="ts-dot is-ko"></i> Manque</span>
			<span class="ts-cal-legend-item"><i class="ts-dot is-grey"></i> À venir / 0h</span>
			<span class="ts-cal-legend-item"><b class="ts-pa-pill is-p">P</b> Présent</span>
			<span class="ts-cal-legend-item"><b class="ts-pa-pill is-a">A</b> Absent</span>
		</div>
		<div id="pwa-cal-grid" class="ts-cal-grid"></div>
	</section>
</main>

<?php
// Confirmation before giving up or deleting a time entry: title, text and button set by the script
require_once __DIR__ . '/../../core/tpl/frontend/dolisirh_pwa_confirm.tpl.php';
?>

<!-- Project picker: the whole screen, the search on top stays above the keyboard, the list fills the rest -->
<dialog id="pwa-picker" class="ts-picker" aria-labelledby="pwa-picker-title">
	<div class="ts-picker__box">
		<div class="ts-picker__head">
			<h2 id="pwa-picker-title" class="ts-picker__title"><?php echo $langs->trans('PwaPickProject'); ?></h2>
			<button type="button" id="pwa-picker-close" class="ts-picker__icon" aria-label="<?php echo dol_escape_htmltag($langs->trans('CloseWindowShort')); ?>"><i class="fas fa-times"></i></button>
		</div>
		<div class="ts-picker__search">
			<i class="fas fa-search" aria-hidden="true"></i>
			<input type="search" id="pwa-picker-search" placeholder="<?php echo dol_escape_htmltag($langs->trans('PwaSearchProject')); ?>" autocomplete="off" enterkeyhint="search" aria-controls="pwa-picker-list">
		</div>
		<ul id="pwa-picker-list" class="ts-picker__list"></ul>
	</div>
</dialog>

<?php if (!empty($team['members'])) : ?>
	<!-- People a manager clocks for: themselves first, then their team -->
	<dialog id="pwa-team-picker" class="ts-picker" aria-labelledby="pwa-team-picker-title">
		<div class="ts-picker__box">
			<div class="ts-picker__head">
				<h2 id="pwa-team-picker-title" class="ts-picker__title"><?php echo $langs->trans('PwaClockFor'); ?></h2>
				<button type="button" id="pwa-team-picker-close" class="ts-picker__icon" aria-label="<?php echo dol_escape_htmltag($langs->trans('CloseWindowShort')); ?>"><i class="fas fa-times"></i></button>
			</div>
			<div class="ts-picker__search">
				<i class="fas fa-search" aria-hidden="true"></i>
				<input type="search" id="pwa-team-picker-search" placeholder="<?php echo dol_escape_htmltag($langs->trans('PwaSearchPerson')); ?>" autocomplete="off" enterkeyhint="search" aria-controls="pwa-team-picker-list">
			</div>
			<ul id="pwa-team-picker-list" class="ts-picker__list"></ul>
		</div>
	</dialog>
<?php endif; ?>

<?php // A note holding "</script>" must not close the data element: "<\/" reads the same in JSON ?>
<script id="dolisirh-pwa-initial-state" type="application/json"><?php echo str_replace('</', '<\/', (string) json_encode($initialState)); ?></script>
<script id="dolisirh-pwa-labels" type="application/json"><?php echo str_replace('</', '<\/', (string) json_encode($labels)); ?></script>
<script id="dolisirh-pwa-team" type="application/json"><?php echo str_replace('</', '<\/', (string) json_encode($team)); ?></script>

<?php
$mediaEditorModalPath = dol_buildpath('/saturne/core/tpl/medias/media_editor_modal.tpl.php', 0);
if (is_readable($mediaEditorModalPath)) {
	include $mediaEditorModalPath;
}
$photoEditorModalPath = dol_buildpath('/saturne/core/tpl/medias/photo_editor_modal.tpl.php', 0);
if (is_readable($photoEditorModalPath)) {
	include $photoEditorModalPath;
}

require_once __DIR__ . '/../../core/tpl/frontend/dolisirh_pwa_bottom_nav.tpl.php';

llxFooter();
$db->close();
