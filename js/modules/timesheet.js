/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * \file    js/modules/timesheet.js
 * \ingroup dolisirh
 * \brief   JavaScript of the payroll items of the timesheet card (core/tpl/timesheet_lines.tpl.php).
 */

/**
 * Init timesheet JS.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @type {Object}
 */
window.dolisirh.timesheet = {};

/**
 * Delay before a quantity changed with the stepper is saved: a few clicks in a row make one save.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @type {number}
 */
window.dolisirh.timesheet.saveDelay = 450;

/**
 * Timesheet init.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @returns {void}
 */
window.dolisirh.timesheet.init = function() {
  window.dolisirh.timesheet.event();
};

/**
 * Timesheet event.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @returns {void}
 */
window.dolisirh.timesheet.event = function() {
  $(document).on('click', '.ts-lines .ts-stepper__btn', window.dolisirh.timesheet.step);
  $(document).on('input', '.ts-lines .ts-stepper__value', window.dolisirh.timesheet.typeQty);
  $(document).on('keydown', '.ts-lines__row .ts-stepper__value', window.dolisirh.timesheet.qtyKeydown);
  $(document).on('blur', '.ts-lines__row .ts-stepper__value', window.dolisirh.timesheet.qtyBlur);
  $(document).on('click', '.ts-lines__add-toggle', window.dolisirh.timesheet.openAddForm);
  $(document).on('click', '.ts-lines__add-cancel', window.dolisirh.timesheet.closeAddForm);
  $(document).on('click', '.ts-lines__edit-toggle', window.dolisirh.timesheet.openEditForm);
  $(document).on('click', '.ts-lines__edit-cancel', window.dolisirh.timesheet.closeEditForm);
  $(document).on('submit', '.ts-lines__edit', window.dolisirh.timesheet.submitEditForm);
};

/**
 * Read a quantity as typed: "1,5" or "1.5".
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @param  {string} value Typed value
 * @return {number}       Quantity, NaN when it is not a number
 */
window.dolisirh.timesheet.parseQty = function(value) {
  value = String(value).trim().replace(/\s/g, '').replace(',', '.');
  return value === '' || !/^\d*\.?\d*$/.test(value) ? NaN : parseFloat(value);
};

/**
 * Write a quantity with the decimal separator of the page, without grouping.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @param  {number} qty Quantity
 * @return {string}     Quantity to display
 */
window.dolisirh.timesheet.formatQty = function(qty) {
  return qty.toLocaleString(document.documentElement.lang || undefined, { useGrouping: false, maximumFractionDigits: 2 });
};

/**
 * Reflect a quantity on its stepper: minus disabled at 0, muted value at 0.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @param  {jQuery} stepper Stepper
 * @param  {number} qty     Quantity
 * @return {void}
 */
window.dolisirh.timesheet.refreshStepper = function(stepper, qty) {
  stepper.toggleClass('is-zero', !(qty > 0));
  stepper.find('.ts-stepper__btn[data-step="-1"]').prop('disabled', !(qty > 0));
};

/**
 * Minus or plus of a stepper.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @return {void}
 */
window.dolisirh.timesheet.step = function() {
  let stepper = $(this).closest('.ts-stepper');
  let input   = stepper.find('.ts-stepper__value');
  let qty     = window.dolisirh.timesheet.parseQty(input.val());
  if (isNaN(qty)) {
    qty = 0;
  }

  qty = Math.max(0, Math.round((qty + parseFloat($(this).data('step'))) * 100) / 100);
  input.val(window.dolisirh.timesheet.formatQty(qty));
  window.dolisirh.timesheet.refreshStepper(stepper, qty);
  window.dolisirh.timesheet.scheduleSave($(this).closest('.ts-lines__row'));
};

/**
 * Quantity typed in a stepper.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @return {void}
 */
window.dolisirh.timesheet.typeQty = function() {
  let qty = window.dolisirh.timesheet.parseQty($(this).val());
  window.dolisirh.timesheet.refreshStepper($(this).closest('.ts-stepper'), qty);
  if (!isNaN(qty)) {
    window.dolisirh.timesheet.scheduleSave($(this).closest('.ts-lines__row'));
  }
};

/**
 * Enter in the quantity of a row saves it at once, Escape puts back the saved quantity.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @param  {KeyboardEvent} event Key event
 * @return {void}
 */
window.dolisirh.timesheet.qtyKeydown = function(event) {
  let row = $(this).closest('.ts-lines__row');
  if (event.key === 'Enter') {
    event.preventDefault();
    window.dolisirh.timesheet.save(row);
  } else if (event.key === 'Escape') {
    window.dolisirh.timesheet.restoreSaved(row);
  }
};

/**
 * Leaving a quantity that is not a number puts back the saved one.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @return {void}
 */
window.dolisirh.timesheet.qtyBlur = function() {
  if (isNaN(window.dolisirh.timesheet.parseQty($(this).val()))) {
    window.dolisirh.timesheet.restoreSaved($(this).closest('.ts-lines__row'));
  }
};

/**
 * Put back the last saved quantity of a row.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @param  {jQuery} row Row of the payroll item
 * @return {void}
 */
window.dolisirh.timesheet.restoreSaved = function(row) {
  let saved = String(row.attr('data-saved'));
  clearTimeout(row.data('saveTimer'));
  row.find('.ts-stepper__value').val(saved);
  window.dolisirh.timesheet.refreshStepper(row.find('.ts-stepper'), window.dolisirh.timesheet.parseQty(saved));
};

/**
 * Save the quantity of a row a little later: the stepper of the add form is not saved, it is posted with the form.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @param  {jQuery} row Row of the payroll item
 * @return {void}
 */
window.dolisirh.timesheet.scheduleSave = function(row) {
  if (!row.length) {
    return;
  }

  clearTimeout(row.data('saveTimer'));
  row.data('saveTimer', setTimeout(function() {
    window.dolisirh.timesheet.save(row);
  }, window.dolisirh.timesheet.saveDelay));
};

/**
 * Save the quantity of a row.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @param  {jQuery} row Row of the payroll item
 * @return {void}
 */
window.dolisirh.timesheet.save = function(row) {
  clearTimeout(row.data('saveTimer'));

  let container = row.closest('.ts-lines');
  let input     = row.find('.ts-stepper__value');
  let state     = row.find('.ts-lines__state');
  let qty       = window.dolisirh.timesheet.parseQty(input.val());
  if (isNaN(qty) || window.dolisirh.timesheet.formatQty(qty) === String(row.attr('data-saved'))) {
    return;
  }

  // Only the answer of the last save of the row is shown
  let sequence = (row.data('saveSequence') || 0) + 1;
  row.data('saveSequence', sequence);
  state.removeClass('is-saved is-error').addClass('is-saving').html('<i class="fas fa-circle-notch fa-spin"></i>');

  $.ajax({
    url: container.data('url'),
    type: 'POST',
    dataType: 'json',
    data: {
      action: 'setlineqty',
      lineid: row.data('lineid'),
      qty: String(qty),
      token: window.saturne.toolbox.getToken()
    },
    success: function(response) {
      if (sequence !== row.data('saveSequence')) {
        return;
      }
      if (response && response.success) {
        row.attr('data-saved', window.dolisirh.timesheet.formatQty(qty));
        row.find('.ts-lines__edit input[name="qty"]').val(window.dolisirh.timesheet.formatQty(qty));
        state.removeClass('is-saving').addClass('is-saved').html('<i class="fas fa-check"></i>').attr('title', state.data('saved-text'));
        clearTimeout(row.data('stateTimer'));
        row.data('stateTimer', setTimeout(function() {
          state.removeClass('is-saved').empty();
        }, 1600));
      } else {
        window.dolisirh.timesheet.saveFailed(row, container.data('error'));
      }
    },
    error: function() {
      if (sequence === row.data('saveSequence')) {
        window.dolisirh.timesheet.saveFailed(row, container.data('error'));
      }
    }
  });
};

/**
 * A quantity could not be saved: the saved one comes back and the error is told.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @param  {jQuery} row     Row of the payroll item
 * @param  {string} message Error message
 * @return {void}
 */
window.dolisirh.timesheet.saveFailed = function(row, message) {
  window.dolisirh.timesheet.restoreSaved(row);
  row.find('.ts-lines__state').removeClass('is-saving is-saved').addClass('is-error').html('<i class="fas fa-exclamation-circle"></i>');
  if (typeof $.jnotify === 'function') {
    $.jnotify(message, 'error', true);
  }
};

/**
 * Show the form to add a payroll item.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @return {void}
 */
window.dolisirh.timesheet.openAddForm = function() {
  let container = $(this).closest('.ts-lines');
  let form      = container.find('.ts-lines__add');

  form.prop('hidden', false);
  $(this).prop('hidden', true);
  form[0].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  form.find('#search_idprod, select#idprod').first().trigger('focus');
};

/**
 * Hide the form to add a payroll item.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @return {void}
 */
window.dolisirh.timesheet.closeAddForm = function() {
  let container = $(this).closest('.ts-lines');

  container.find('.ts-lines__add').prop('hidden', true);
  container.find('.ts-lines__add-toggle').prop('hidden', false);
};

/**
 * Show the precision form of a payroll item.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @return {void}
 */
window.dolisirh.timesheet.openEditForm = function() {
  let row  = $(this).closest('.ts-lines__row');
  let form = row.find('.ts-lines__edit');

  row.addClass('is-editing');
  form.prop('hidden', false);
  form.find('textarea').trigger('focus');
};

/**
 * Hide the precision form of a payroll item.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @return {void}
 */
window.dolisirh.timesheet.closeEditForm = function() {
  let row = $(this).closest('.ts-lines__row');

  row.removeClass('is-editing');
  row.find('.ts-lines__edit').prop('hidden', true);
};

/**
 * The precision form posts the quantity shown by the stepper, saved or not yet.
 *
 * @memberof DoliSIRH_TimeSheet
 *
 * @return {void}
 */
window.dolisirh.timesheet.submitEditForm = function() {
  let row = $(this).closest('.ts-lines__row');
  let qty = window.dolisirh.timesheet.parseQty(row.find('.ts-stepper__value').val());

  clearTimeout(row.data('saveTimer'));
  $(this).find('input[name="qty"]').val(isNaN(qty) ? String(row.attr('data-saved')) : String(qty));
};
