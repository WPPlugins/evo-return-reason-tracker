/* global jQuery, wcrrtData */
(function ($) {
	'use strict';

	var activeCell = null;
	var activeOrderId = 0;
	var activeEventId = 0;
	var activeEventType = 'manual';
	var modalReturnFocus = null;
	var reasonsFormDirty = false;
	var reasonsFormInitialState = '';

	function getI18n(key, fallback) {
		return wcrrtData && wcrrtData.i18n && wcrrtData.i18n[key] ? wcrrtData.i18n[key] : fallback;
	}

	function getReasons() {
		return wcrrtData && wcrrtData.reasons ? wcrrtData.reasons : {};
	}

	function getEventTypes() {
		return wcrrtData && wcrrtData.eventTypes ? wcrrtData.eventTypes : {};
	}

	function ensureModal() {
		if ($('#wcrrt-reason-modal').length) {
			return;
		}

		var $modal = $('<div/>', {
			id: 'wcrrt-reason-modal',
			class: 'wcrrt-modal',
			'aria-hidden': 'true'
		});

		var $dialog = $('<div/>', {
			class: 'wcrrt-modal-dialog',
			role: 'dialog',
			'aria-modal': 'true',
			'aria-labelledby': 'wcrrt-modal-title'
		});

		var $header = $('<div/>', { class: 'wcrrt-modal-header' });
		$header.append($('<h2/>', { id: 'wcrrt-modal-title', text: getI18n('addReason', 'Add return reason') }));
		$header.append($('<button/>', {
			type: 'button',
			class: 'wcrrt-modal-close',
			'aria-label': getI18n('cancel', 'Cancel'),
			text: '×'
		}));

		var $body = $('<div/>', { class: 'wcrrt-modal-body' });

		var $eventField = $('<label/>', { class: 'wcrrt-field' });
		$eventField.append($('<span/>', { text: getI18n('eventType', 'Event type') }));

		var $eventSelect = $('<select/>', { id: 'wcrrt-event-type', class: 'wcrrt-input' });
		$.each(getEventTypes(), function (type, label) {
			$eventSelect.append($('<option/>', { value: type, text: label }));
		});
		$eventField.append($eventSelect);

		var $reasonField = $('<label/>', { class: 'wcrrt-field' });
		$reasonField.append($('<span/>', { text: getI18n('reason', 'Reason') }));

		var $reasonSelect = $('<select/>', { id: 'wcrrt-reason-id', class: 'wcrrt-input' });
		$reasonSelect.append($('<option/>', { value: '', text: getI18n('chooseReasonOption', 'Choose a reason') }));
		$.each(getReasons(), function (reasonId, reason) {
			$reasonSelect.append($('<option/>', { value: reasonId, text: reason.label || reasonId }));
		});
		$reasonField.append($reasonSelect);

		var $noteField = $('<label/>', { class: 'wcrrt-field' });
		$noteField.append($('<span/>', { text: getI18n('note', 'Internal note') }));
		$noteField.append($('<textarea/>', { id: 'wcrrt-note', class: 'wcrrt-input', rows: 3, placeholder: getI18n('noteHelp', 'Optional staff note.') }));

		var $error = $('<div/>', { class: 'wcrrt-modal-error', role: 'alert', 'aria-live': 'polite' }).hide();

		$body.append($eventField, $reasonField, $noteField, $error);

		var $footer = $('<div/>', { class: 'wcrrt-modal-footer' });
		$footer.append($('<button/>', { type: 'button', class: 'button wcrrt-modal-cancel', text: getI18n('cancel', 'Cancel') }));
		$footer.append($('<button/>', { type: 'button', class: 'button button-primary wcrrt-modal-save', text: getI18n('save', 'Save reason') }));

		$dialog.append($header, $body, $footer);
		$modal.append($dialog);
		$('body').append($modal);
	}

	function openModal($cell, orderId, eventId, eventType) {
		ensureModal();

		modalReturnFocus = document.activeElement;
		activeCell = $cell;
		activeOrderId = parseInt(orderId, 10) || 0;
		activeEventId = parseInt(eventId, 10) || 0;
		activeEventType = eventType || 'manual';

		$('#wcrrt-modal-title').text(activeEventId ? getI18n('needsReason', 'Needs reason') : getI18n('addReason', 'Add return reason'));
		$('#wcrrt-event-type').val(activeEventType);
		$('#wcrrt-reason-id').val('');
		$('#wcrrt-note').val('');
		$('.wcrrt-modal-error').hide().text('');

		if (activeEventId) {
			$('#wcrrt-event-type').prop('disabled', true);
		} else {
			$('#wcrrt-event-type').prop('disabled', false);
		}

		$('#wcrrt-reason-modal').addClass('is-open').attr('aria-hidden', 'false');
		$('#wcrrt-reason-id').trigger('focus');
	}

	function closeModal() {
		$('#wcrrt-reason-modal').removeClass('is-open').attr('aria-hidden', 'true');

		if (modalReturnFocus && document.contains(modalReturnFocus)) {
			$(modalReturnFocus).trigger('focus');
		}

		modalReturnFocus = null;
		activeCell = null;
		activeOrderId = 0;
		activeEventId = 0;
		activeEventType = 'manual';
	}

	function setCellLoading($cell, isLoading) {
		if (!$cell || !$cell.length) {
			return;
		}

		$cell.toggleClass('wcrrt-is-loading', !!isLoading);
		$cell.find('button').prop('disabled', !!isLoading);
	}

	function showCellError($cell, message) {
		if (!$cell || !$cell.length) {
			return;
		}

		$cell.find('.wcrrt-inline-error').text(message || getI18n('genericError', 'Could not save return reason.')).show();
	}

	function hideCellError($cell) {
		if (!$cell || !$cell.length) {
			return;
		}

		$cell.find('.wcrrt-inline-error').hide().text('');
	}

	function escapeHtml(value) {
		return $('<div/>').text(value || '').html();
	}

	function renderBadge(event) {
		var eventId = parseInt(event.id, 10) || 0;
		var status = event.status || 'needs_reason';
		var eventType = event.event_type || 'manual';
		var label;

		if (status === 'needs_reason' || !event.reason_id) {
			return $('<button/>', {
				type: 'button',
				class: 'wcrrt-badge wcrrt-badge-needs-reason wcrrt-assign-reason-button',
				'data-event-id': eventId,
				'data-event-type': eventType
			}).append(
				$('<span/>', { class: 'wcrrt-badge-dot', 'aria-hidden': 'true' }),
				$('<span/>', { class: 'wcrrt-badge-label', text: getI18n('needsReason', 'Needs reason') })
			);
		}

		label = (event.event_label || eventType) + ': ' + (event.reason_label || event.reason_id);

		return $('<span/>', {
			class: 'wcrrt-badge wcrrt-badge-assigned',
			'data-event-id': eventId,
			'data-event-type': eventType
		}).append(
			$('<span/>', { class: 'wcrrt-badge-dot', 'aria-hidden': 'true' }),
			$('<span/>', { class: 'wcrrt-badge-label', text: label })
		);
	}

	function renderPanelEvent(event) {
		var eventId = parseInt(event.id, 10) || 0;
		var orderId = parseInt(event.order_id, 10) || 0;
		var status = event.status || 'assigned';
		var eventType = event.event_label || event.event_type || 'Manual';
		var reason = event.reason_label || event.reason_id || getI18n('needsReason', 'Needs reason');
		var note = event.note || '';
		var createdAt = event.created_at || '';
		var $item = $('<li/>', { class: 'wcrrt-order-event', 'data-event-id': eventId, 'data-order-id': orderId });

		$item.append(
			$('<div/>', { class: 'wcrrt-order-event-header' }).append(
				$('<span/>', { class: 'wcrrt-order-event-type', text: eventType }),
				$('<span/>', { class: 'wcrrt-order-event-status wcrrt-status-' + status, text: event.status_label || status.charAt(0).toUpperCase() + status.slice(1).replace('_', ' ') })
			),
			$('<div/>', { class: 'wcrrt-order-event-reason' }).append(
				$('<strong/>', { text: getI18n('reasonLabel', 'Reason:') }),
				document.createTextNode(' ' + reason)
			)
		);

		if (note) {
			$item.append($('<div/>', { class: 'wcrrt-order-event-note' }).append(
				$('<strong/>', { text: getI18n('noteLabel', 'Note:') }),
				document.createTextNode(' ' + note)
			));
		}

		if (createdAt) {
			$item.append($('<div/>', { class: 'wcrrt-order-event-footer', text: createdAt }));
		}

		if (eventId && orderId) {
			$item.append(
				$('<div/>', { class: 'wcrrt-order-event-actions' }).append(
					$('<button/>', {
						type: 'button',
						class: 'button-link-delete wcrrt-delete-event-button',
						'data-event-id': eventId,
						'data-order-id': orderId,
						text: getI18n('voidEvent', 'Void reason event')
					})
				)
			);
		}

		return $item;
	}

	function refreshCell($cell, events) {
		var $badges = $cell.find('.wcrrt-badges').empty();

		if (!events || !events.length) {
			$badges.append($('<span/>', { class: 'wcrrt-empty-state', text: getI18n('noEvents', 'No reason events') }));
			return;
		}

		events.forEach(function (event) {
			$badges.append(renderBadge(event));
		});
	}

	function refreshPanel($panel, events) {
		var $wrap = $panel.find('.wcrrt-order-panel-events-wrap');
		var $list = $wrap.find('.wcrrt-order-events');

		$wrap.find('.wcrrt-order-panel-empty').remove();

		if (!$list.length) {
			$list = $('<ul/>', { class: 'wcrrt-order-events' });
			$wrap.append($list);
		}

		$list.empty();

		if (!events || !events.length) {
			$list.hide();
			$wrap.prepend($('<p/>', { class: 'wcrrt-order-panel-empty', text: getI18n('panelEmpty', 'No return reason events have been recorded for this order yet.') }));
			return;
		}

		$list.show();
		events.forEach(function (event) {
			$list.append(renderPanelEvent(event));
		});
	}

	function saveReason() {
		var reasonId = $('#wcrrt-reason-id').val();
		var note = $('#wcrrt-note').val();
		var eventType = $('#wcrrt-event-type').val() || activeEventType || 'manual';
		var action = activeEventId ? 'wcrrt_assign_event' : 'wcrrt_create_event';
		var payload;

		$('.wcrrt-modal-error').hide().text('');

		if (!reasonId) {
			$('.wcrrt-modal-error').text(getI18n('reasonRequired', 'Choose a reason before saving.')).show();
			return;
		}

		payload = {
			action: action,
			nonce: wcrrtData.nonce,
			order_id: activeOrderId,
			reason_id: reasonId,
			note: note
		};

		if (activeEventId) {
			payload.event_id = activeEventId;
		} else {
			payload.event_type = eventType;
		}

		setCellLoading(activeCell, true);

		$.post(wcrrtData.ajaxUrl, payload)
			.done(function (response) {
				if (!response || !response.success) {
					showCellError(activeCell, response && response.data && response.data.message ? response.data.message : getI18n('genericError', 'Could not save return reason.'));
					return;
				}

				hideCellError(activeCell);
				refreshCell(activeCell, response.data.events || []);
				closeModal();
			})
			.fail(function (xhr) {
				var message = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
					? xhr.responseJSON.data.message
					: getI18n('genericError', 'Could not save return reason.');

				showCellError(activeCell, message);
			})
			.always(function () {
				setCellLoading(activeCell, false);
			});
	}

	function savePanelEvent($button) {
		var $panel = $button.closest('.wcrrt-order-panel');
		var orderId = parseInt($panel.data('order-id') || $panel.find('.wcrrt-panel-order-id').val(), 10) || 0;
		var eventType = $panel.find('.wcrrt-panel-event-type').val() || 'manual';
		var eventLabel = $panel.find('.wcrrt-panel-event-type option:selected').text() || eventType;
		var reasonId = $panel.find('.wcrrt-panel-reason-id').val();
		var reasonLabel = $panel.find('.wcrrt-panel-reason-id option:selected').text() || reasonId;
		var note = $panel.find('.wcrrt-panel-note').val();
		var $message = $panel.find('.wcrrt-panel-message');

		$message.hide().removeClass('is-error is-success').text('');

		if (!reasonId) {
			$message.addClass('is-error').text(getI18n('chooseReason', 'Choose a reason.')).show();
			return;
		}

		$panel.addClass('wcrrt-is-loading');
		$button.prop('disabled', true);

		$.post(wcrrtData.ajaxUrl, {
			action: 'wcrrt_create_event',
			nonce: wcrrtData.nonce,
			order_id: orderId,
			event_type: eventType,
			reason_id: reasonId,
			note: note
		})
			.done(function (response) {
				var events;

				if (!response || !response.success) {
					$message.addClass('is-error').text(response && response.data && response.data.message ? response.data.message : getI18n('genericError', 'Could not save return reason.')).show();
					return;
				}

				events = response.data && response.data.events && response.data.events.length ? response.data.events : [{
					event_type: eventType,
					event_label: eventLabel,
					reason_id: reasonId,
					reason_label: reasonLabel,
					status: 'assigned',
					status_label: getI18n('assigned', 'Assigned'),
					note: note
				}];

				refreshPanel($panel, events);
				$panel.find('.wcrrt-panel-reason-id').val('');
				$panel.find('.wcrrt-panel-note').val('');
				$message.addClass('is-success').text(getI18n('eventAdded', 'Reason event added.')).show();
			})
			.fail(function (xhr) {
				var message = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
					? xhr.responseJSON.data.message
					: getI18n('genericError', 'Could not save return reason.');
				$message.addClass('is-error').text(message).show();
			})
			.always(function () {
				$panel.removeClass('wcrrt-is-loading');
				$button.prop('disabled', false);
			});
	}

	function deletePanelEvent($button) {
		var $panel = $button.closest('.wcrrt-order-panel');
		var orderId = parseInt($button.data('order-id') || $panel.data('order-id') || $panel.find('.wcrrt-panel-order-id').val(), 10) || 0;
		var eventId = parseInt($button.data('event-id'), 10) || 0;
		var $message = $panel.find('.wcrrt-panel-message');

		if (!eventId || !orderId) {
			$message.hide().removeClass('is-success').addClass('is-error').text(getI18n('missingEvent', 'The return reason event could not be identified.')).show();
			return;
		}

		if (!window.confirm(getI18n('voidConfirm', 'Void this reason event? It will be removed from active views, but its history will be preserved.'))) {
			return;
		}

		$message.hide().removeClass('is-error is-success').text('');
		$panel.addClass('wcrrt-is-loading');
		$button.prop('disabled', true);

		$.post(wcrrtData.ajaxUrl, {
			action: 'wcrrt_delete_event',
			nonce: wcrrtData.nonce,
			order_id: orderId,
			event_id: eventId
		})
			.done(function (response) {
				if (!response || !response.success) {
					$message.addClass('is-error').text(response && response.data && response.data.message ? response.data.message : getI18n('voidError', 'Could not void the return reason event.')).show();
					return;
				}

				refreshPanel($panel, response.data.events || []);
				$message.addClass('is-success').text(getI18n('voided', 'Reason event voided. History was preserved.')).show();
			})
			.fail(function (xhr) {
				var message = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
					? xhr.responseJSON.data.message
					: getI18n('voidError', 'Could not void the return reason event.');
				$message.addClass('is-error').text(message).show();
			})
			.always(function () {
				$panel.removeClass('wcrrt-is-loading');
				$button.prop('disabled', false);
			});
	}

	function assignQueueEvent($button) {
		var $assign = $button.closest('.wcrrt-queue-assign');
		var $row = $button.closest('.wcrrt-queue-row');
		var orderId = parseInt($assign.data('order-id') || $row.data('order-id'), 10) || 0;
		var eventId = parseInt($assign.data('event-id') || $row.data('event-id'), 10) || 0;
		var reasonId = $assign.find('.wcrrt-queue-reason-id').val();
		var note = $assign.find('.wcrrt-queue-note').val();
		var $message = $assign.find('.wcrrt-queue-message');

		$message.hide().removeClass('is-error is-success').text('');

		if (!reasonId) {
			$message.addClass('is-error').text(getI18n('chooseReason', 'Choose a reason.')).show();
			return;
		}

		$row.addClass('wcrrt-is-loading');
		$button.prop('disabled', true);

		$.post(wcrrtData.ajaxUrl, {
			action: 'wcrrt_assign_event',
			nonce: wcrrtData.nonce,
			order_id: orderId,
			event_id: eventId,
			reason_id: reasonId,
			note: note
		})
			.done(function (response) {
				if (!response || !response.success) {
					$message.addClass('is-error').text(response && response.data && response.data.message ? response.data.message : getI18n('genericError', 'Could not save return reason.')).show();
					return;
				}

				$('.wcrrt-queue-announcer').text(getI18n('queueSaved', 'Reason assigned.'));
				$row.addClass('wcrrt-row-complete');
				window.setTimeout(function () {
					$row.remove();

					if (!$('.wcrrt-needs-reason-table tbody .wcrrt-queue-row').length) {
						$('.wcrrt-needs-reason-table').hide();
						$('.wcrrt-queue-empty').show();
					}
				}, window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 150);
			})
			.fail(function (xhr) {
				var message = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
					? xhr.responseJSON.data.message
					: getI18n('genericError', 'Could not save return reason.');
				$message.addClass('is-error').text(message).show();
			})
			.always(function () {
				$row.removeClass('wcrrt-is-loading');
				$button.prop('disabled', false);
			});
	}

	function consumeRowEvent(event) {
		event.stopPropagation();
	}

	function preventControlHijack(event) {
		event.preventDefault();
		event.stopPropagation();
	}

	function openAddReasonFromButton($button, event) {
		var $cell = $button.closest('.wcrrt-reasons-cell');

		event.preventDefault();
		event.stopPropagation();

		openModal($cell, $button.data('order-id') || $cell.data('order-id'), 0, 'manual');
	}

	function openAssignReasonFromButton($button, event) {
		var $cell = $button.closest('.wcrrt-reasons-cell');

		event.preventDefault();
		event.stopPropagation();

		openModal($cell, $cell.data('order-id'), $button.data('event-id'), $button.data('event-type') || 'manual');
	}

	$(document).on('pointerdown mousedown mouseup click dblclick keydown', '.wcrrt-reasons-cell, .wcrrt-reasons-cell *, .wcrrt-add-reason-button, .wcrrt-add-reason-button *, .wcrrt-badge, .wcrrt-badge *', consumeRowEvent);

	$(document).on('pointerdown mousedown', '.wcrrt-add-reason-button, .wcrrt-assign-reason-button', preventControlHijack);

	$(document).on('pointerup click', '.wcrrt-add-reason-button', function (event) {
		var $button = $(this);

		if (event.type === 'click' && $button.data('opened-on-pointerup')) {
			$button.removeData('opened-on-pointerup');
			event.preventDefault();
			event.stopPropagation();
			return;
		}

		openAddReasonFromButton($button, event);

		if (event.type === 'pointerup') {
			$button.data('opened-on-pointerup', true);
		}
	});

	$(document).on('pointerup click', '.wcrrt-assign-reason-button', function (event) {
		var $button = $(this);

		if (event.type === 'click' && $button.data('opened-on-pointerup')) {
			$button.removeData('opened-on-pointerup');
			event.preventDefault();
			event.stopPropagation();
			return;
		}

		openAssignReasonFromButton($button, event);

		if (event.type === 'pointerup') {
			$button.data('opened-on-pointerup', true);
		}
	});

	$(document).on('click', '.wcrrt-panel-save-event', function (event) {
		event.preventDefault();
		savePanelEvent($(this));
	});

	$(document).on('click', '.wcrrt-delete-event-button', function (event) {
		event.preventDefault();
		deletePanelEvent($(this));
	});

	$(document).on('click', '.wcrrt-queue-assign-button', function (event) {
		event.preventDefault();
		assignQueueEvent($(this));
	});

	$(document).on('click', '.wcrrt-modal-close, .wcrrt-modal-cancel', function (event) {
		event.preventDefault();
		closeModal();
	});

	$(document).on('click', '.wcrrt-modal-save', function (event) {
		event.preventDefault();
		saveReason();
	});

	function updateReasonsDirtyState() {
		var $form = $('.wcrrt-reasons-form');

		if (!$form.length) {
			return;
		}

		reasonsFormDirty = $form.serialize() !== reasonsFormInitialState;
		$('.wcrrt-unsaved-state')
			.text(reasonsFormDirty ? getI18n('unsaved', 'Unsaved changes') : getI18n('saved', 'All changes saved'))
			.toggleClass('is-unsaved', reasonsFormDirty);
	}

	$(function () {
		var $form = $('.wcrrt-reasons-form');

		if ($form.length) {
			reasonsFormInitialState = $form.serialize();
			updateReasonsDirtyState();
		}
	});

	$(document).on('input change', '.wcrrt-reasons-form input, .wcrrt-reasons-form textarea, .wcrrt-reasons-form select', updateReasonsDirtyState);

	$(document).on('submit', '.wcrrt-reasons-form', function (event) {
		if ($(this).find('.wcrrt-remove-reason:checked').length && !window.confirm(getI18n('removeConfirm', 'Remove the selected custom reasons? Existing event history will keep its stored reason labels.'))) {
			event.preventDefault();
			return;
		}

		reasonsFormDirty = false;
	});

	$(window).on('beforeunload', function () {
		if (reasonsFormDirty) {
			return getI18n('unsavedChanges', 'You have unsaved changes to return reasons. Leave without saving?');
		}
	});

	$(document).on('keydown', function (event) {
		var $modal = $('#wcrrt-reason-modal');
		var $focusable;
		var first;
		var last;

		if (!$modal.hasClass('is-open')) {
			return;
		}

		if (event.key === 'Escape') {
			event.preventDefault();
			closeModal();
			return;
		}

		if (event.key !== 'Tab') {
			return;
		}

		$focusable = $modal.find('button:not(:disabled), select:not(:disabled), textarea:not(:disabled), input:not(:disabled), a[href]').filter(':visible');
		first = $focusable.get(0);
		last = $focusable.get($focusable.length - 1);

		if (!$focusable.length) {
			event.preventDefault();
			return;
		}

		if (event.shiftKey && document.activeElement === first) {
			event.preventDefault();
			$(last).trigger('focus');
		} else if (!event.shiftKey && document.activeElement === last) {
			event.preventDefault();
			$(first).trigger('focus');
		}
	});
})(jQuery);

