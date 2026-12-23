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
 * \file    js/modules/timesheetClock.js
 * \ingroup dolisirh
 * \brief   Timesheets page: select days of one or several employees and clock them at once (core/tpl/timesheet_clock.tpl.php).
 *          Click: clock the day. Tick of the day or ctrl + click: add or remove a day. Shift + click: select up to the day. Escape: unselect.
 */

/**
 * Init timesheetClock JS.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @type {Object}
 */
window.dolisirh.timesheetClock = {};

/**
 * Day the shift + click range starts from.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @type {HTMLElement|null}
 */
window.dolisirh.timesheetClock.anchor = null;

/**
 * Days that may be clocked.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @type {string}
 */
window.dolisirh.timesheetClock.daySelector = '.ts-cal-day.is-clockable';

/**
 * TimesheetClock init.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @returns {void}
 */
window.dolisirh.timesheetClock.init = function() {
  if (document.getElementById('ts-clock-modal')) {
    window.dolisirh.timesheetClock.event();
  }
};

/**
 * TimesheetClock event.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @returns {void}
 */
window.dolisirh.timesheetClock.event = function() {
  const clock = window.dolisirh.timesheetClock;

  $(document).on('click', clock.daySelector, clock.clickDay);
  // Shift + click also selects the text in between
  $(document).on('mousedown', clock.daySelector, function(event) {
    if (event.shiftKey) {
      event.preventDefault();
    }
  });
  // Before Saturne, that closes the window on Escape even when only the list of the select2 is to be closed
  document.addEventListener('keydown', clock.keydown, true);
  $('#ts-clock-open').on('click', clock.open);
  $('#ts-clock-open-all').on('click', clock.openForAll);
  $('#ts-clock-clear').on('click', clock.clear);
  $('#ts-clock-save').on('click', clock.save);
  $('#ts-clock-skip, #ts-clock-expected').on('change', clock.renderModal);

  // In the window: the list of the select2 would open behind it otherwise
  if ($.fn.select2) {
    $('#ts-clock-target').select2({
      dropdownParent: $('#ts-clock-modal .modal-container'),
      width: '100%'
    });
  }
};

/**
 * Click on a day: alone it is clocked, with ctrl or on its tick it joins or leaves the selection, with shift the selection extends to it.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @param  {MouseEvent} event Click
 * @returns {void}
 */
window.dolisirh.timesheetClock.clickDay = function(event) {
  const clock  = window.dolisirh.timesheetClock;
  const adding = event.ctrlKey || event.metaKey || event.target.classList.contains('ts-cal-check');

  event.preventDefault();
  // A mouse click leaves no focus frame behind, that the next key would show. The keyboard keeps its own (detail 0)
  if (event.detail > 0) {
    this.blur();
  }

  if (event.shiftKey && clock.anchor && document.contains(clock.anchor)) {
    if (!adding) {
      $(clock.daySelector).removeClass('is-selected');
    }
    clock.range(clock.anchor, this).forEach(function(day) {
      day.classList.add('is-selected');
    });
    clock.renderBar();
    return;
  }

  clock.anchor = this;
  if (adding || event.shiftKey) {
    this.classList.toggle('is-selected');
    clock.renderBar();
    return;
  }

  $(clock.daySelector).removeClass('is-selected');
  this.classList.add('is-selected');
  clock.renderBar();
  clock.open();
};

/**
 * Days between two days, as in a spreadsheet: every employee between the two rows, every date between the two dates.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @param  {HTMLElement}   from First day clicked
 * @param  {HTMLElement}   to   Last day clicked
 * @returns {HTMLElement[]}
 */
window.dolisirh.timesheetClock.range = function(from, to) {
  const rows    = Array.from(document.querySelectorAll('.ts-emp-row'));
  const indexes = [rows.indexOf(from.closest('.ts-emp-row')), rows.indexOf(to.closest('.ts-emp-row'))].sort((a, b) => a - b);
  const dates   = [from.dataset.date, to.dataset.date].sort();

  return rows.slice(indexes[0], indexes[1] + 1).flatMap(function(row) {
    return Array.from(row.querySelectorAll(window.dolisirh.timesheetClock.daySelector)).filter(function(day) {
      return day.dataset.date >= dates[0] && day.dataset.date <= dates[1];
    });
  });
};

/**
 * Extend the dates selected to every employee working on them, then open the window.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @returns {void}
 */
window.dolisirh.timesheetClock.openForAll = function() {
  const clock = window.dolisirh.timesheetClock;
  const dates = new Set(clock.selected().map(day => day.dataset.date));

  document.querySelectorAll(clock.daySelector + '[data-workday="1"]').forEach(function(day) {
    if (dates.has(day.dataset.date)) {
      day.classList.add('is-selected');
    }
  });

  clock.renderBar();
  clock.open();
};

/**
 * Days selected.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @returns {HTMLElement[]}
 */
window.dolisirh.timesheetClock.selected = function() {
  return Array.from(document.querySelectorAll(window.dolisirh.timesheetClock.daySelector + '.is-selected'));
};

/**
 * Whether the time expected on a day is already clocked.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @param  {HTMLElement} day Day
 * @returns {boolean}
 */
window.dolisirh.timesheetClock.isFull = function(day) {
  return day.dataset.full === '1';
};

/**
 * Time left to clock on a day to reach the one expected, in seconds.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @param  {HTMLElement} day Day
 * @returns {number}
 */
window.dolisirh.timesheetClock.remaining = function(day) {
  return Number(day.dataset.remaining);
};

/**
 * Whether each day takes the time expected on it, instead of the duration typed.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @returns {boolean}
 */
window.dolisirh.timesheetClock.isExpectedTime = function() {
  const clock = window.dolisirh.timesheetClock;

  return document.getElementById('ts-clock-expected').checked && clock.selected().some(day => clock.remaining(day) > 0);
};

/**
 * Days the window is about to clock: the ones selected, without the full ones when the box says so.
 * With the time expected, the days without any time left are out.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @returns {HTMLElement[]}
 */
window.dolisirh.timesheetClock.daysToClock = function() {
  const clock = window.dolisirh.timesheetClock;
  const days  = clock.selected();
  const left  = days.filter(day => !clock.isFull(day));

  if (clock.isExpectedTime()) {
    return days.filter(day => clock.remaining(day) > 0);
  }

  // Only full days: they were chosen on purpose, the box is not shown
  return left.length && document.getElementById('ts-clock-skip').checked ? left : days;
};

/**
 * Days by employee, in the order of the page.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @param  {HTMLElement[]} days Days
 * @returns {Map<string, {name: string, days: HTMLElement[]}>}
 */
window.dolisirh.timesheetClock.byEmployee = function(days) {
  const employees = new Map();

  days.forEach(function(day) {
    if (!employees.has(day.dataset.userId)) {
      employees.set(day.dataset.userId, { name: day.closest('.ts-emp-row').dataset.userName, days: [] });
    }
    employees.get(day.dataset.userId).days.push(day);
  });

  return employees;
};

/**
 * Days in a row of an employee, as periods. The week-ends the page does not show do not cut a period.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @param  {HTMLElement[]}   days Days selected of one employee, in the order of the page
 * @returns {HTMLElement[][]}     First and last day of each period, the same one for a day alone
 */
window.dolisirh.timesheetClock.periods = function(days) {
  const rowDays = Array.from(days[0].closest('.ts-emp-row').querySelectorAll(window.dolisirh.timesheetClock.daySelector));
  const periods = [];

  days.forEach(function(day) {
    const last = periods[periods.length - 1];
    if (last && rowDays.indexOf(day) === rowDays.indexOf(last[1]) + 1) {
      last[1] = day;
    } else {
      periods.push([day, day]);
    }
  });

  return periods;
};

/**
 * Number with its label: "1 day", "16 days".
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @param  {number} count Number
 * @param  {string} one   Name of the label for one (data-label-*)
 * @param  {string} many  Name of the label for several
 * @returns {string}
 */
window.dolisirh.timesheetClock.countLabel = function(count, one, many) {
  return document.getElementById('ts-clock-modal').dataset[count > 1 ? many : one].replace('__NB__', String(count));
};

/**
 * "5 days, 2 employees".
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @param  {HTMLElement[]} days Days
 * @returns {string}
 */
window.dolisirh.timesheetClock.summary = function(days) {
  const clock = window.dolisirh.timesheetClock;

  return clock.countLabel(days.length, 'labelDay', 'labelDays') + ', ' + clock.countLabel(clock.byEmployee(days).size, 'labelPerson', 'labelPeople');
};

/**
 * Show the bar of the selection, hidden while nothing is selected.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @returns {void}
 */
window.dolisirh.timesheetClock.renderBar = function() {
  const clock = window.dolisirh.timesheetClock;
  const days  = clock.selected();

  document.getElementById('ts-clock-bar').hidden = days.length === 0;
  document.querySelector('#ts-clock-bar .ts-clock-bar__text').textContent = clock.summary(days);
};

/**
 * Unselect every day.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @returns {void}
 */
window.dolisirh.timesheetClock.clear = function() {
  const clock = window.dolisirh.timesheetClock;

  $(clock.daySelector).removeClass('is-selected');
  clock.anchor = null;
  clock.renderBar();
};

/**
 * Escape closes the window, then unselects the days. Ctrl + Enter saves.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @param  {KeyboardEvent} event Key
 * @returns {void}
 */
window.dolisirh.timesheetClock.keydown = function(event) {
  const clock  = window.dolisirh.timesheetClock;
  const isOpen = $('#ts-clock-modal').hasClass('modal-active');

  if (event.key === 'Escape') {
    // The list of the select2 closes first, alone
    if ($('#ts-clock-modal .select2-container--open').length) {
      event.stopPropagation();
      $('#ts-clock-target').select2('close');
      return;
    }
    if (isOpen) {
      $('#ts-clock-modal').removeClass('modal-active');
    } else {
      clock.clear();
    }
  } else if (event.key === 'Enter' && isOpen && ((event.ctrlKey || event.metaKey) || event.target.type === 'number')) {
    event.preventDefault();
    clock.save();
  }
};

/**
 * Open the window on the days selected. The project and the comment are the ones of the previous time.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @returns {void}
 */
window.dolisirh.timesheetClock.open = function() {
  const clock = window.dolisirh.timesheetClock;

  if (!clock.selected().length) {
    return;
  }

  document.getElementById('ts-clock-skip').checked     = true;
  document.getElementById('ts-clock-expected').checked = false;
  clock.renderModal();
  clock.showError('');
  document.getElementById('ts-clock-modal').classList.add('modal-active');
  document.getElementById('ts-clock-hour').focus();
};

/**
 * Write in the window the days about to be clocked and their duration.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @returns {void}
 */
window.dolisirh.timesheetClock.renderModal = function() {
  const clock     = window.dolisirh.timesheetClock;
  const modal     = document.getElementById('ts-clock-modal');
  const days      = clock.daysToClock();
  const employees = Array.from(clock.byEmployee(days).values());

  // Asked only when some of the days selected are full and others are not. The time expected leaves the full ones out by itself
  const selected   = clock.selected();
  const isExpected = clock.isExpectedTime();
  const fullCount  = selected.filter(clock.isFull).length;
  const skipLine   = document.getElementById('ts-clock-skip-line');
  skipLine.hidden = isExpected || fullCount === 0 || fullCount === selected.length;
  skipLine.querySelector('span').textContent = modal.dataset.labelSkip.replace('__NB__', String(fullCount));

  document.getElementById('ts-clock-title').textContent = employees.length === 1
    ? modal.dataset.labelFor.replace('__NAME__', () => employees[0].name)
    : clock.summary(days);

  // What is about to be written, person by person
  const list = document.getElementById('ts-clock-days');
  // The weekday is dropped with several employees, for their periods to hold on a line
  const dayLabel = function(day) {
    return employees.length > 1 ? day.dataset.label.split(' ').pop() : day.dataset.label;
  };
  list.replaceChildren(...employees.map(function(employee) {
    const element = function(tag, className, text) {
      const node = document.createElement(tag);
      node.className = className;
      node.textContent = text;
      return node;
    };

    const item    = element('li', 'ts-clock-modal__employee', '');
    const periods = element('span', 'ts-clock-modal__periods', '');
    clock.periods(employee.days).forEach(function(period) {
      const isAlone = period[0] === period[1];
      periods.append(element('span', 'ts-clock-modal__period', isAlone ? dayLabel(period[0]) : dayLabel(period[0]) + ' \u2192 ' + dayLabel(period[1])));
    });

    if (employees.length > 1) {
      item.append(element('strong', 'ts-clock-modal__name', employee.name));
    }
    item.append(periods, element('span', 'ts-clock-modal__count', clock.countLabel(employee.days.length, 'labelDay', 'labelDays')));
    return item;
  }));

  // Not offered when no time is expected on the days selected: week-ends, full days, no working hours
  const expectedMinutes = Math.round(selected.reduce((total, day) => total + clock.remaining(day), 0) / 60);
  const expectedLine    = document.getElementById('ts-clock-expected-line');
  expectedLine.hidden = expectedMinutes === 0;
  expectedLine.querySelector('span').textContent = modal.dataset.labelExpected.replace(
    '__TIME__',
    String(Math.floor(expectedMinutes / 60)).padStart(2, '0') + ':' + String(expectedMinutes % 60).padStart(2, '0')
  );

  // The time left to clock, when it is the same on every day
  const remaining = Array.from(new Set(days.map(clock.remaining)));
  const minutes   = remaining.length === 1 && remaining[0] > 0 ? Math.round(remaining[0] / 60) : 0;
  document.getElementById('ts-clock-hour').value = minutes ? Math.floor(minutes / 60) : '';
  document.getElementById('ts-clock-min').value  = minutes ? minutes % 60 : '';
  document.getElementById('ts-clock-hour').disabled = isExpected;
  document.getElementById('ts-clock-min').disabled  = isExpected;

  const full = document.getElementById('ts-clock-full');
  full.hidden = days.length !== 1;
  full.href   = days[0].href;
};

/**
 * Show an error in the window, or hide it with an empty text.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @param  {string} text Error
 * @returns {void}
 */
window.dolisirh.timesheetClock.showError = function(text) {
  const error = document.getElementById('ts-clock-error');

  error.textContent = text;
  error.hidden      = text === '';
};

/**
 * Clock the days selected, then show the new time of the employees.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @returns {void}
 */
window.dolisirh.timesheetClock.save = function() {
  const clock = window.dolisirh.timesheetClock;
  const modal = document.getElementById('ts-clock-modal');
  const save  = document.getElementById('ts-clock-save');

  if (save.disabled) {
    return;
  }
  save.disabled = true;
  clock.showError('');

  // Many days take a few seconds
  const icon = save.querySelector('i');
  icon.className = 'fas fa-spinner fa-spin';

  const days       = clock.daysToClock();
  const userIds    = Array.from(clock.byEmployee(days).keys());
  const isExpected = clock.isExpectedTime();

  $.ajax({
    url: modal.dataset.url + '?action=clock_days&token=' + encodeURIComponent(modal.dataset.token),
    type: 'POST',
    contentType: 'application/json',
    dataType: 'json',
    data: JSON.stringify({
      days: days.map(day => ({
        user_id: Number(day.dataset.userId),
        date: day.dataset.date,
        ...(isExpected ? { duration: clock.remaining(day) } : {})
      })),
      target: document.getElementById('ts-clock-target').value,
      hour: Number(document.getElementById('ts-clock-hour').value) || 0,
      min: Number(document.getElementById('ts-clock-min').value) || 0,
      note: document.getElementById('ts-clock-note').value
    })
  }).done(function(answer) {
    if (!answer.success) {
      clock.showError(answer.error);
      return;
    }
    document.getElementById('ts-clock-note').value = '';
    modal.classList.remove('modal-active');
    clock.clear();
    if (typeof $.jnotify === 'function') {
      $.jnotify(answer.message);
    }
    clock.refresh(userIds);
  }).fail(function() {
    clock.showError(modal.dataset.labelError);
  }).always(function() {
    save.disabled = false;
    icon.className = 'fas fa-save';
  });
};

/**
 * Read the rows of some employees again.
 *
 * @memberof DoliSIRH_TimeSheetClock
 *
 * @param  {string[]} userIds Employees
 * @returns {void}
 */
window.dolisirh.timesheetClock.refresh = function(userIds) {
  const modal = document.getElementById('ts-clock-modal');
  const list  = document.querySelector('.ts-emp-list');

  $.get(modal.dataset.url, { year: list.dataset.year, month: list.dataset.month, refresh_users: userIds.join(',') }).done(function(html) {
    const page = new DOMParser().parseFromString(html, 'text/html');

    page.querySelectorAll('.ts-emp-row').forEach(function(row) {
      const current = document.querySelector('.ts-emp-row[data-user-id="' + row.dataset.userId + '"]');
      if (current) {
        current.replaceWith(document.importNode(row, true));
      }
    });

    // The token may change at each page (MAIN_SECURITY_CSRF_TOKEN_RENEWAL_ON_EACH_CALL)
    const newModal = page.getElementById('ts-clock-modal');
    if (newModal) {
      modal.dataset.token = newModal.dataset.token;
    }
  }).fail(function() {
    window.location.reload();
  });
};
