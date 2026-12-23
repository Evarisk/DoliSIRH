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
 * \file    core/tpl/timesheet_clock.tpl.php
 * \ingroup dolisirh
 * \brief   Timesheets page: bar of the days selected and window clocking them (js/modules/timesheetClock.js)
 */

/**
 * @var DoliDB    $db
 * @var Translate $langs
 * @var bool      $canClockForEveryone Whether the user may clock for every employee
 */
?>

<div class="ts-clock-bar" id="ts-clock-bar" role="status" hidden>
    <span class="ts-clock-bar__text"></span>
    <button type="button" class="ts-clock-bar__btn ts-clock-bar__btn--primary" id="ts-clock-open"><i class="fas fa-clock"></i> <?php echo $langs->trans('PwaClockStartAction'); ?></button>
    <?php if ($canClockForEveryone) : ?>
        <button type="button" class="ts-clock-bar__btn ts-clock-bar__btn--primary" id="ts-clock-open-all"><i class="fas fa-users"></i> <?php echo $langs->trans('TimeSheetClockForAll'); ?></button>
    <?php endif; ?>
    <button type="button" class="ts-clock-bar__btn" id="ts-clock-clear"><?php echo $langs->trans('TimeSheetClockClear'); ?></button>
</div>

<div class="wpeo-modal modal-timespent modal-close-only-with-button ts-clock-modal" id="ts-clock-modal"
     data-url="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>"
     data-token="<?php echo newToken(); ?>"
     data-label-day="<?php echo dol_escape_htmltag($langs->transnoentities('TimeSheetClockOneDay', '__NB__')); ?>"
     data-label-days="<?php echo dol_escape_htmltag($langs->transnoentities('TimeSheetClockDays', '__NB__')); ?>"
     data-label-person="<?php echo dol_escape_htmltag($langs->transnoentities('TimeSheetClockOnePerson', '__NB__')); ?>"
     data-label-people="<?php echo dol_escape_htmltag($langs->transnoentities('TimeSheetClockPeople', '__NB__')); ?>"
     data-label-skip="<?php echo dol_escape_htmltag($langs->transnoentities('TimeSheetClockSkipFull', '__NB__')); ?>"
     data-label-expected="<?php echo dol_escape_htmltag($langs->transnoentities('TimeSheetClockExpected', '__TIME__')); ?>"
     data-label-for="<?php echo dol_escape_htmltag($langs->transnoentities('PwaClockStartFor', '__NAME__')); ?>"
     data-label-error="<?php echo dol_escape_htmltag($langs->transnoentities('PwaNetworkError')); ?>">
    <div class="modal-container wpeo-modal-event" role="dialog" aria-modal="true" aria-labelledby="ts-clock-title">
        <div class="modal-header">
            <div class="modal-close"><i class="fas fa-times"></i></div>
        </div>
        <div class="modal-content">
            <h2 class="ts-clock-modal__title" id="ts-clock-title"></h2>
            <ul class="ts-clock-modal__days" id="ts-clock-days"></ul>
            <label class="ts-clock-modal__skip" id="ts-clock-skip-line" hidden><input type="checkbox" id="ts-clock-skip" checked> <span></span></label>

            <div class="title"><strong><i class="fas fa-project-diagram"></i> <label for="ts-clock-target"><?php echo $langs->trans('TimeSheetClockTarget'); ?></label></strong></div>
            <select id="ts-clock-target" class="ts-clock-modal__target">
                <?php foreach (timesheet_get_clock_targets($db, $langs) as $groupLabel => $targets) : ?>
                    <optgroup label="<?php echo dol_escape_htmltag($groupLabel); ?>">
                        <?php foreach ($targets as $targetKey => $targetLabel) : ?>
                            <option value="<?php echo dol_escape_htmltag($targetKey); ?>"><?php echo dol_escape_htmltag($targetLabel); ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>

            <div class="title"><strong><i class="far fa-clock"></i> <?php echo $langs->trans('TimeSheetClockDuration'); ?></strong></div>
            <div class="ts-clock-modal__duration">
                <input type="number" id="ts-clock-hour" class="timespent-hour" placeholder="H" min="0" max="24" aria-label="<?php echo dol_escape_htmltag($langs->trans('Hours')); ?>"> :
                <input type="number" id="ts-clock-min" class="timespent-min" placeholder="mn" min="0" max="59" aria-label="<?php echo dol_escape_htmltag($langs->trans('Minutes')); ?>">
            </div>
            <label class="ts-clock-modal__skip" id="ts-clock-expected-line" hidden><input type="checkbox" id="ts-clock-expected"> <span></span></label>

            <div class="title"><strong><i class="far fa-comment-alt"></i> <label for="ts-clock-note"><?php echo $langs->trans('Comment'); ?></label></strong></div>
            <textarea id="ts-clock-note" class="timespent-comment" rows="3"></textarea>

            <p class="ts-clock-modal__error" id="ts-clock-error" role="alert" hidden></p>
        </div>
        <div class="modal-footer">
            <a class="ts-clock-modal__full" id="ts-clock-full" href="#" target="_blank" hidden><?php echo $langs->trans('TimeSheetClockFullPage'); ?> <i class="fas fa-external-link-alt"></i></a>
            <button type="button" class="ts-clock-bar__btn ts-clock-bar__btn--primary" id="ts-clock-save"><i class="fas fa-save"></i> <?php echo $langs->trans('Save'); ?></button>
        </div>
    </div>
</div>
