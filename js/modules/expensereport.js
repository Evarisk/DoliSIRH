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
 * \file    js/modules/expensereport.js
 * \ingroup dolisirh
 * \brief   JavaScript controller for the expense receipts page of the DoliSIRH PWA
 */

window.dolisirh = window.dolisirh || {};
window.dolisirh.expensereport = {
	state: null,
	labels: {},
	// Receipt open in the sheet
	receipt: null,
	busy: false,
	// Longest side of a photo sent, in pixels: a receipt stays readable and weighs a few hundred KB
	maxSide: 2000,
	typeKey: 'dolisirh_pwa_expense_type',
};

/**
 * Initialize the module when on the expense receipts page.
 *
 * @returns {void}
 */
window.dolisirh.expensereport.init = function() {
	if (!document.getElementById('dolisirh-pwa-expense')) {
		return;
	}

	var expense = window.dolisirh.expensereport;
	expense.state = window.dolisirh.pwa.readJsonScript('dolisirh-expense-initial-state', null);
	expense.labels = window.dolisirh.pwa.readJsonScript('dolisirh-expense-labels', {});
	expense.bindEvents();
	expense.render();
};

/**
 * Translated label, with its parameter.
 *
 * @param {string} key Label key
 * @param {string|number} [arg] Value put in place of %s
 * @returns {string}
 */
window.dolisirh.expensereport.label = function(key, arg) {
	return (window.dolisirh.expensereport.labels[key] || '').replace('%s', arg === undefined ? '' : arg);
};

/**
 * Bind the page: photo buttons, drop on a computer, report choice, list and sheet.
 *
 * @returns {void}
 */
window.dolisirh.expensereport.bindEvents = function() {
	var expense = window.dolisirh.expensereport;
	var pageEl = document.getElementById('dolisirh-pwa-expense');
	var sheet = document.getElementById('expense-sheet');

	window.dolisirh.pwa.bindConfirmEvents();

	['camera', 'gallery'].forEach(function(source) {
		var input = document.getElementById('expense-input-' + source);
		document.getElementById('expense-btn-' + source).addEventListener('click', function() {
			input.click();
		});
		input.addEventListener('change', function() {
			var files = Array.prototype.slice.call(input.files);
			// The same photo can be picked again
			input.value = '';
			expense.sendPhotos(files);
		});
	});

	['dragover', 'dragleave', 'drop'].forEach(function(eventName) {
		document.addEventListener(eventName, function(e) {
			e.preventDefault();
			pageEl.classList.toggle('is-dropping', eventName === 'dragover' && !expense.busy && !sheet.open);
			if (eventName === 'drop' && !sheet.open && e.dataTransfer) {
				expense.sendPhotos(Array.prototype.slice.call(e.dataTransfer.files));
			}
		});
	});

	// The user picker of Dolibarr is a select2: its change is a jQuery event, which a native listener does not hear
	window.jQuery('#expense-user-select').on('change', function() {
		expense.show({ user_id: parseInt(this.value, 10) });
	});
	['prev', 'next'].forEach(function(way) {
		document.getElementById('expense-month-' + way).addEventListener('click', function() {
			var month = expense.state[way + '_month'];
			if (month && !expense.busy) {
				expense.show({ month: month });
			}
		});
	});
	document.getElementById('expense-report-select').addEventListener('change', function(e) {
		expense.show({ report_id: parseInt(e.target.value, 10) });
	});

	document.getElementById('expense-list').addEventListener('click', function(e) {
		var card = e.target.closest('[data-receipt-id]');
		if (card) {
			expense.openSheet(parseInt(card.getAttribute('data-receipt-id'), 10));
		}
	});

	document.getElementById('expense-types').addEventListener('click', function(e) {
		var typeBtn = e.target.closest('[data-type-id]');
		if (typeBtn) {
			expense.selectType(parseInt(typeBtn.getAttribute('data-type-id'), 10));
		}
	});

	document.getElementById('expense-form').addEventListener('submit', function(e) {
		e.preventDefault();
		expense.save();
	});
	document.getElementById('expense-btn-delete').addEventListener('click', expense.remove);
	['expense-btn-close', 'expense-btn-later'].forEach(function(id) {
		document.getElementById(id).addEventListener('click', function() {
			sheet.close();
		});
	});
};

/**
 * Send a request to the page.
 *
 * @param {string} action Action name
 * @param {Object|FormData} payload JSON payload, or form with a photo
 * @returns {Promise<Object>}
 */
window.dolisirh.expensereport.post = function(action, payload) {
	var expense = window.dolisirh.expensereport;
	var url = document.getElementById('dolisirh-pwa-expense').getAttribute('data-ajax-url');
	var isForm = payload instanceof FormData;

	return fetch(url + '?action=' + action + '&token=' + encodeURIComponent(window.dolisirh.pwa.getToken()), {
		method: 'POST',
		credentials: 'same-origin',
		headers: isForm ? {} : { 'Content-Type': 'application/json' },
		body: isForm ? payload : JSON.stringify(payload),
	})
		.then(function(r) { return r.json(); })
		.catch(function() {
			return { success: false, error: expense.label('networkError') };
		});
};

/**
 * Person and month shown, sent with every request: the answer gives their state back.
 *
 * @param {Object} [data] Data of the request
 * @returns {Object}
 */
window.dolisirh.expensereport.shown = function(data) {
	var state = window.dolisirh.expensereport.state || {};
	return Object.assign({ user_id: state.user_id || 0, month: state.month || '' }, data || {});
};

/**
 * Show another person, month or report of the month.
 *
 * @param {Object} change user_id, month or report_id
 * @returns {void}
 */
window.dolisirh.expensereport.show = function(change) {
	var expense = window.dolisirh.expensereport;
	// Another person or month starts from its own report
	var data = expense.shown(Object.assign({ report_id: 0 }, change));
	expense.post('pwa_expense_state', data).then(function(answer) {
		expense.applyAnswer(answer);
		window.scrollTo(0, 0);
	});
};

/**
 * Take the state of an answer and show its error, if any.
 *
 * @param {Object} answer Answer of the page
 * @returns {boolean} Whether the request succeeded
 */
window.dolisirh.expensereport.applyAnswer = function(answer) {
	var expense = window.dolisirh.expensereport;
	if (answer.state) {
		expense.state = answer.state;
	}
	expense.render();
	if (!answer.success) {
		window.dolisirh.pwa.showMsg(answer.error || expense.label('error'), 'err');
	}
	return !!answer.success;
};

/**
 * Photo reduced before it is sent, in JPEG. The browser turns it upright and drops its location data.
 *
 * @param {File} file Photo picked or taken
 * @returns {Promise<Blob>} The file itself when the browser cannot read it
 */
window.dolisirh.expensereport.shrink = function(file) {
	var maxSide = window.dolisirh.expensereport.maxSide;

	return new Promise(function(resolve) {
		var url = URL.createObjectURL(file);
		var img = new Image();
		img.onload = function() {
			var ratio = Math.min(1, maxSide / Math.max(img.naturalWidth, img.naturalHeight));
			var canvas = document.createElement('canvas');
			canvas.width = Math.round(img.naturalWidth * ratio);
			canvas.height = Math.round(img.naturalHeight * ratio);
			var context = canvas.getContext('2d');
			// A transparent screenshot would turn black in JPEG
			context.fillStyle = '#ffffff';
			context.fillRect(0, 0, canvas.width, canvas.height);
			context.drawImage(img, 0, 0, canvas.width, canvas.height);
			URL.revokeObjectURL(url);
			canvas.toBlob(function(blob) {
				resolve(blob || file);
			}, 'image/jpeg', 0.85);
		};
		img.onerror = function() {
			URL.revokeObjectURL(url);
			resolve(file);
		};
		img.src = url;
	});
};

/**
 * Send photos one after the other. A single photo opens its sheet, several wait in the list.
 *
 * @param {File[]} files Photos
 * @returns {Promise<void>}
 */
window.dolisirh.expensereport.sendPhotos = async function(files) {
	var expense = window.dolisirh.expensereport;
	if (expense.busy || !files.length || (expense.state && expense.state.blocked)) {
		return;
	}

	var photos = files.filter(function(file) {
		return file.type.indexOf('image/') === 0;
	});
	if (!photos.length) {
		window.dolisirh.pwa.showMsg(expense.label('notAPhoto'), 'err');
		return;
	}

	expense.busy = true;
	window.dolisirh.pwa.showMsg('');
	var errors = [];
	var sentIds = [];
	for (var i = 0; i < photos.length; i++) {
		expense.renderBar(photos.length > 1 ? (i + 1) + '/' + photos.length : '');
		var form = new FormData();
		form.append('userfile', await expense.shrink(photos[i]), photos[i].name || 'photo.jpg');
		// The first photo may create the report of the person and month shown: the next ones follow it
		var shown = expense.shown({ report_id: expense.state ? expense.state.report_id : 0 });
		Object.keys(shown).forEach(function(key) {
			form.append(key, shown[key]);
		});

		var answer = await expense.post('pwa_expense_upload', form);
		if (answer.state) {
			expense.state = answer.state;
			expense.renderList();
		}
		if (answer.success) {
			sentIds.push(answer.file_id);
		} else {
			errors.push(answer.error || expense.label('error'));
		}
	}
	expense.busy = false;
	expense.render();

	if (errors.length) {
		var prefix = photos.length > 1 ? sentIds.length + '/' + photos.length + ' - ' : '';
		window.dolisirh.pwa.showMsg(prefix + errors[0], 'err');
	} else if (sentIds.length > 1) {
		window.dolisirh.pwa.showMsg(expense.label('addedSeveral', sentIds.length), 'ok');
	} else {
		window.dolisirh.pwa.showMsg(expense.label('added'), 'ok');
		expense.openSheet(sentIds[0]);
	}
};

/**
 * Render the whole page.
 *
 * @returns {void}
 */
window.dolisirh.expensereport.render = function() {
	var expense = window.dolisirh.expensereport;
	if (!expense.state) {
		return;
	}
	expense.renderReport();
	expense.renderList();
	expense.renderBar('');
};

/**
 * Render the report that takes the photos. The choice only shows when there is one.
 *
 * @returns {void}
 */
window.dolisirh.expensereport.renderReport = function() {
	var state = window.dolisirh.expensereport.state;
	var select = document.getElementById('expense-report-select');
	var label = document.getElementById('expense-report-label');
	var link = document.getElementById('expense-report-link');
	var current = state.choices.find(function(choice) {
		return choice.id === state.report_id;
	});

	select.replaceChildren.apply(select, state.choices.map(function(choice) {
		return new Option(choice.label, choice.id, false, choice.id === state.report_id);
	}));
	select.hidden = state.choices.length < 2;
	label.hidden = !select.hidden;
	label.textContent = current ? current.label : '';

	// Only the picker is told: the page does not ask for the state again
	var userSelect = document.getElementById('expense-user-select');
	if (userSelect && parseInt(userSelect.value, 10) !== state.user_id) {
		window.jQuery(userSelect).val(String(state.user_id)).trigger('change.select2');
	}

	document.getElementById('expense-month-label').textContent = state.month_label;
	document.getElementById('expense-month-next').disabled = !state.next_month;

	document.getElementById('expense-report').hidden = !state.choices.length;
	document.getElementById('expense-report-total').textContent = state.total;
	document.getElementById('expense-refused').hidden = !state.refused;
	document.getElementById('expense-sent').hidden = !state.readonly;
	link.hidden = !state.card_url;
	link.href = state.card_url || '#';
};

/**
 * Render the photos of the report. A photo without amount is what remains to be done: it shows in red.
 *
 * @returns {void}
 */
window.dolisirh.expensereport.renderList = function() {
	var expense = window.dolisirh.expensereport;
	var state = expense.state;
	var esc = window.dolisirh.pwa.esc;
	var missingEl = document.getElementById('expense-missing');
	var otherEl = document.getElementById('expense-other-lines');
	var missing = state.receipts.filter(function(receipt) {
		return !receipt.line_id;
	}).length;

	document.getElementById('expense-list').innerHTML = state.receipts.map(function(receipt) {
		var details = [receipt.day, receipt.comment].filter(Boolean).join(' · ');
		return '<li><button type="button" class="ts-expense-item' + (receipt.line_id ? '' : ' is-missing') + '" data-receipt-id="' + receipt.id + '">'
			+ '<span class="ts-expense-item__thumb">' + (receipt.thumb ? '<img src="' + esc(receipt.thumb) + '" alt="" loading="lazy">' : '<i class="fas fa-file-alt"></i>') + '</span>'
			+ '<span class="ts-expense-item__text">'
			+ '<span class="ts-expense-item__type">' + esc(receipt.line_id ? receipt.type : expense.label('receipt')) + '</span>'
			+ (details ? '<span class="ts-expense-item__details">' + esc(details) + '</span>' : '')
			+ '</span>'
			+ '<span class="ts-expense-item__amount">' + esc(receipt.line_id ? receipt.price : expense.label('toComplete')) + '</span>'
			+ '</button></li>';
	}).join('');

	missingEl.hidden = missing === 0;
	missingEl.textContent = expense.label('toCompleteNb', missing);
	otherEl.hidden = state.other_lines === 0;
	otherEl.textContent = expense.label('otherLines', state.other_lines);
	document.getElementById('expense-empty').hidden = state.readonly || state.receipts.length > 0;
};

/**
 * Render the photo buttons, which show the progress while photos are sent.
 *
 * @param {string} progress Photo being sent out of all, empty for a single one
 * @returns {void}
 */
window.dolisirh.expensereport.renderBar = function(progress) {
	var expense = window.dolisirh.expensereport;
	var labelEl = document.getElementById('expense-btn-camera-label');
	labelEl.dataset.label = labelEl.dataset.label || labelEl.textContent;
	labelEl.textContent = expense.busy ? expense.label('sending', progress).trim() : labelEl.dataset.label;

	document.getElementById('expense-btn-camera').disabled = expense.busy;
	document.getElementById('expense-btn-gallery').disabled = expense.busy;
	['expense-report-select', 'expense-user-select', 'expense-month-prev'].forEach(function(id) {
		var field = document.getElementById(id);
		if (field) {
			field.disabled = expense.busy;
		}
	});
	document.getElementById('expense-month-next').disabled = expense.busy || !(expense.state && expense.state.next_month);
	document.getElementById('expense-bar').hidden = !!(expense.state && expense.state.blocked);
};

/**
 * Open the sheet of a photo, filled with its line or with the defaults: today, and the type used last.
 *
 * @param {number} receiptId Id of the photo
 * @returns {void}
 */
window.dolisirh.expensereport.openSheet = function(receiptId) {
	var expense = window.dolisirh.expensereport;
	var sheet = document.getElementById('expense-sheet');
	var receipt = expense.state.receipts.find(function(item) {
		return item.id === receiptId;
	});
	if (!receipt || expense.busy) {
		return;
	}

	expense.receipt = receipt;
	document.getElementById('expense-photo-link').hidden = !receipt.photo;
	document.getElementById('expense-photo-link').href = receipt.photo;
	document.getElementById('expense-photo').src = receipt.photo;
	document.getElementById('expense-amount').value = receipt.line_id ? receipt.amount.toFixed(2).replace('.', ',') : '';
	document.getElementById('expense-date').value = receipt.date || expense.state.default_date;
	document.getElementById('expense-comment').value = receipt.comment;
	expense.showSheetError('');
	expense.selectType(receipt.type_id || parseInt(window.dolisirh.pwa.storageGet(expense.typeKey), 10) || 0);

	// A report already sent is only looked at
	var readonly = !!expense.state.readonly;
	sheet.querySelectorAll('input, .ts-sheet__type').forEach(function(field) {
		field.disabled = readonly;
	});
	document.getElementById('expense-btn-later').hidden = readonly || !!receipt.line_id;
	document.getElementById('expense-btn-save').hidden = readonly;
	document.getElementById('expense-btn-delete').hidden = readonly;

	sheet.showModal();
	// showModal() focuses the first button: the amount is what is asked for, unless it is already there
	if (!receipt.line_id && !readonly) {
		document.getElementById('expense-amount').focus();
	}
};

/**
 * Select a type of fees, the first one when the type asked for is not offered.
 *
 * @param {number} typeId Id of the type
 * @returns {void}
 */
window.dolisirh.expensereport.selectType = function(typeId) {
	var expense = window.dolisirh.expensereport;
	var buttons = Array.prototype.slice.call(document.querySelectorAll('#expense-types [data-type-id]'));
	var isOffered = buttons.some(function(btn) {
		return parseInt(btn.getAttribute('data-type-id'), 10) === typeId;
	});
	// A type set on the core card and not offered here is kept, unless another one is chosen
	if (!isOffered && !(expense.receipt && expense.receipt.type_id === typeId && typeId) && buttons.length) {
		typeId = parseInt(buttons[0].getAttribute('data-type-id'), 10);
	}

	expense.typeId = typeId;
	buttons.forEach(function(btn) {
		var isActive = parseInt(btn.getAttribute('data-type-id'), 10) === typeId;
		btn.classList.toggle('is-active', isActive);
		btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
	});
};

/**
 * Show an error in the sheet: the message of the page is under it.
 *
 * @param {string} text Error, empty to hide it
 * @returns {void}
 */
window.dolisirh.expensereport.showSheetError = function(text) {
	var errorEl = document.getElementById('expense-sheet-error');
	errorEl.textContent = text;
	errorEl.hidden = !text;
};

/**
 * Save the amount of the photo open in the sheet.
 *
 * @returns {void}
 */
window.dolisirh.expensereport.save = function() {
	var expense = window.dolisirh.expensereport;
	var saveBtn = document.getElementById('expense-btn-save');
	if (!expense.receipt || saveBtn.disabled) {
		return;
	}

	saveBtn.disabled = true;
	expense.post('pwa_expense_save', expense.shown({
		file_id: expense.receipt.id,
		report_id: expense.state.report_id,
		amount: document.getElementById('expense-amount').value,
		type_id: expense.typeId,
		date: document.getElementById('expense-date').value,
		comment: document.getElementById('expense-comment').value,
	})).then(function(answer) {
		saveBtn.disabled = false;
		if (!answer.success) {
			expense.showSheetError(answer.error || expense.label('error'));
			return;
		}
		window.dolisirh.pwa.storageSet(expense.typeKey, String(expense.typeId));
		document.getElementById('expense-sheet').close();
		expense.applyAnswer(answer);
		window.dolisirh.pwa.showMsg(answer.warning || expense.label('saved'), answer.warning ? 'info' : 'ok');
	});
};

/**
 * Delete the photo open in the sheet, with its line, once confirmed.
 *
 * @returns {void}
 */
window.dolisirh.expensereport.remove = function() {
	var expense = window.dolisirh.expensereport;
	var receipt = expense.receipt;

	window.dolisirh.pwa.confirm(expense.label('deleteTitle'), expense.label('deleteText'), expense.label('deleteOk')).then(function(confirmed) {
		if (!confirmed) {
			return;
		}
		expense.post('pwa_expense_delete', expense.shown({ file_id: receipt.id, report_id: expense.state.report_id })).then(function(answer) {
			document.getElementById('expense-sheet').close();
			if (expense.applyAnswer(answer)) {
				window.dolisirh.pwa.showMsg(expense.label('deleted'), 'ok');
			}
		});
	});
};
