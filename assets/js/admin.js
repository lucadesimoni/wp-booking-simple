/**
 * Admin JavaScript for WP Booking Simple
 */

(function($) {
	'use strict';

	$(document).ready(function() {
		// Initialize calendar if on calendar page
		if ($('#wpbs-calendar').length) {
			initCalendar();
		}

		// Handle booking deletion
		$('.wpbs-delete-booking').on('click', handleDeleteBooking);

		// Handle booking view
		$('.wpbs-view-booking').on('click', handleViewBooking);

		// Handle status changes (confirm / cancel)
		$('.wpbs-set-status').on('click', handleStatusChange);

		// Booking edit modal
		$(document).on('click', '.wpbs-modal-close, .wpbs-modal-backdrop', closeModal);
		$(document).on('keydown', function(e) {
			if (e.key === 'Escape') { closeModal(); }
		});
		$('#wpbs-recalc-price').on('click', recalcPrice);
		$('#wpbs-edit-form').on('submit', saveBooking);
		$('#wpbs-send-reminder').on('click', sendReminder);

		// Settings page tabs
		if ($('.wpbs-settings-tabs').length) {
			initSettingsTabs();
		}

		// Insert German starter email templates
		$('#wpbs-insert-de').on('click', insertGermanTemplates);
	});

	/**
	 * Fill the guest email templates (confirmation / cancellation / reminder)
	 * with ready-made German text from the button's data-templates payload.
	 */
	function insertGermanTemplates() {
		var data;
		try {
			data = JSON.parse(decodeURIComponent(escape(window.atob(this.getAttribute('data-templates')))));
		} catch (e) {
			try { data = JSON.parse(window.atob(this.getAttribute('data-templates'))); } catch (e2) { return; }
		}
		var i18n = (window.wpbsAdmin && wpbsAdmin.i18n) || {};
		if (!window.confirm(i18n.confirmInsertDe)) {
			return;
		}
		Object.keys(data).forEach(function (slug) {
			var subj = document.getElementById('wpbsl_email_' + slug + '_subject');
			var body = document.getElementById('wpbsl_email_' + slug + '_body');
			if (subj) { subj.value = data[slug].subject; }
			if (body) { body.value = data[slug].body; }
		});
		var msg = document.getElementById('wpbs-insert-de-msg');
		if (msg) {
			msg.style.color = '#0a7d28';
			msg.textContent = i18n.insertedDe;
		}
	}

	/**
	 * Tabbed navigation on the settings screen. Keeps everything in one form
	 * (so a single Save persists all tabs) while showing one section at a time.
	 */
	function initSettingsTabs() {
		const tabs = $('.wpbs-settings-tabs .nav-tab');

		function activate(slug) {
			if (!slug || !$('.wpbs-tab-panel[data-tab="' + slug + '"]').length) {
				slug = tabs.first().data('tab');
			}
			tabs.removeClass('nav-tab-active')
				.filter('[data-tab="' + slug + '"]').addClass('nav-tab-active');
			$('.wpbs-tab-panel').removeClass('is-active')
				.filter('[data-tab="' + slug + '"]').addClass('is-active');
			$('#wpbsl_active_tab').val(slug);
		}

		tabs.on('click', function(e) {
			e.preventDefault();
			const slug = $(this).data('tab');
			if (history.replaceState) {
				history.replaceState(null, '', '#' + slug);
			} else {
				window.location.hash = slug;
			}
			activate(slug);
		});

		// Restore from the URL hash (e.g. after following an anchored link),
		// otherwise keep whatever the server marked active (survives Save).
		const fromHash = window.location.hash.replace('#', '');
		if (fromHash) {
			activate(fromHash);
		}
	}

	/**
	 * Handle confirm/cancel status changes from the bookings list
	 */
	function handleStatusChange(e) {
		e.preventDefault();

		const link = $(this);
		const bookingId = link.data('id');
		const status = link.data('status');
		const row = link.closest('tr');

		if (status === 'cancelled' && !confirm(wpbsAdmin.i18n.confirmCancel)) {
			return;
		}

		$.ajax({
			url: wpbsAdmin.ajaxUrl,
			type: 'POST',
			data: {
				action: 'wpbsl_update_status',
				nonce: wpbsAdmin.nonce,
				id: bookingId,
				status: status
			},
			success: function(response) {
				if (response.success) {
					const label = status.charAt(0).toUpperCase() + status.slice(1);
					row.find('.wpbs-status')
						.removeClass('wpbs-status-pending wpbs-status-confirmed wpbs-status-cancelled')
						.addClass('wpbs-status-' + status)
						.text(label);

					if (status === 'confirmed' || status === 'cancelled') {
						row.find('.wpbs-set-status[data-status="confirmed"]').remove();
					}
					if (status === 'cancelled') {
						row.find('.wpbs-set-status[data-status="cancelled"]').remove();
					}
				} else {
					alert((response.data && response.data.message) || wpbsAdmin.i18n.genericError);
				}
			},
			error: function() {
				alert(wpbsAdmin.i18n.genericError);
			}
		});
	}

	/**
	 * Initialize FullCalendar
	 */
	function initCalendar() {
		// Wait for FullCalendar to be available
		if (typeof FullCalendar === 'undefined') {
			setTimeout(initCalendar, 100);
			return;
		}

		const calendarEl = document.getElementById('wpbs-calendar');
		if (!calendarEl) {
			return;
		}

		const calendar = new FullCalendar.Calendar(calendarEl, {
			initialView: 'dayGridMonth',
			initialDate: calendarEl.dataset.initialDate || undefined,
			headerToolbar: {
				left: 'prev,next today',
				center: 'title',
				right: 'dayGridMonth,listMonth'
			},
			firstDay: 1,
			displayEventTime: false,
			eventDidMount: function(info) {
				const p = info.event.extendedProps || {};
				const parts = [];
				if (p.status) { parts.push(p.status); }
				if (typeof p.guests !== 'undefined') { parts.push(p.guests + ' guests'); }
				if (p.owner) { parts.push('Owner: ' + p.owner); }
				if (p.checkIn && p.checkOut) { parts.push(p.checkIn + ' → ' + p.checkOut); }
				info.el.setAttribute('title', info.event.title + (parts.length ? ' — ' + parts.join(', ') : ''));
			},
			events: function(fetchInfo, successCallback, failureCallback) {
				$.ajax({
					url: wpbsAdmin.ajaxUrl,
					type: 'GET',
					data: {
						action: 'wpbsl_get_bookings',
						nonce: wpbsAdmin.nonce,
						start: fetchInfo.startStr,
						end: fetchInfo.endStr
					},
					success: function(response) {
						if (response.success) {
							successCallback(response.data);
						} else {
							failureCallback();
						}
					},
					error: function() {
						failureCallback();
					}
				});
			},
			eventClick: function(info) {
				// Show booking details
				viewBookingDetails(info.event.id);
			},
			eventDisplay: 'block',
			height: 'auto'
		});

		calendar.render();
	}

	/**
	 * Open the booking view/edit modal and populate it.
	 */
	function viewBookingDetails(bookingId) {
		const $modal = $('#wpbs-modal');
		if (!$modal.length) {
			return;
		}

		$.ajax({
			url: wpbsAdmin.ajaxUrl,
			type: 'POST',
			data: { action: 'wpbsl_get_booking', nonce: wpbsAdmin.nonce, id: bookingId },
			success: function(response) {
				if (!response.success) {
					alert((response.data && response.data.message) || wpbsAdmin.i18n.genericError);
					return;
				}
				populateModal(response.data.booking);
				renderHistory(response.data.history);
				$('#wpbs-edit-msg').text('');
				openModal();
			},
			error: function() { alert(wpbsAdmin.i18n.genericError); }
		});
	}

	function setVal(field, value) {
		$('#wpbs-f-' + field).val(typeof value === 'undefined' || value === null ? '' : value);
	}

	function populateModal(b) {
		$('#wpbs-modal-id').text('#' + b.id);
		['id','first_name','last_name','email','phone','check_in','check_out','adults','kids',
		 'owner','total_price','status','payment_status','payment_method','amount_paid','notes'].forEach(function(f) {
			setVal(f, b[f]);
		});
		setVal('visitors_welcome', (b.visitors_welcome == 1) ? '1' : '0');

		let stored = {};
		try { stored = b.nightly_guests ? JSON.parse(b.nightly_guests) : {}; } catch (err) { stored = {}; }
		nightlyOverrides = {};
		Object.keys(stored || {}).forEach(function(d) {
			nightlyOverrides[d] = { adults: String(stored[d][0]), kids: String(stored[d][1]) };
		});
		buildNightly();
		$('#wpbs-nightly-details').prop('open', Object.keys(nightlyOverrides).length > 0);
	}

	// Per-night corrections typed into the editor, keyed by date.
	let nightlyOverrides = {};

	function stayNights() {
		const ci = $('#wpbs-f-check_in').val();
		const co = $('#wpbs-f-check_out').val();
		const out = [];
		if (!ci || !co) { return out; }
		const d = new Date(ci + 'T12:00:00Z');
		const end = new Date(co + 'T12:00:00Z');
		while (d < end && out.length < 366) {
			out.push(d.toISOString().slice(0, 10));
			d.setUTCDate(d.getUTCDate() + 1);
		}
		return out;
	}

	function buildNightly() {
		const $wrap = $('#wpbs-nightly-table');
		if (!$wrap.length) { return; }
		const i18n = wpbsAdmin.i18n || {};
		const baseA = $('#wpbs-f-adults').val() || '0';
		const baseK = $('#wpbs-f-kids').val() || '0';
		const nights = stayNights();
		const fmt = new Intl.DateTimeFormat(document.documentElement.lang || undefined, { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });

		const $table = $('<table class="widefat striped wpbs-nightly"></table>');
		$table.append($('<thead><tr><th></th><th></th><th></th></tr></thead>'));
		$table.find('th').eq(0).text(i18n.night || 'Night');
		$table.find('th').eq(1).text(i18n.adults || 'Adults');
		$table.find('th').eq(2).text(i18n.kids || 'Kids');
		const $body = $('<tbody></tbody>');
		nights.forEach(function(date) {
			const o = nightlyOverrides[date] || {};
			const $tr = $('<tr></tr>');
			$tr.append($('<th scope="row"></th>').text(fmt.format(new Date(date + 'T12:00:00Z'))));
			['adults', 'kids'].forEach(function(kind) {
				const $in = $('<input type="number" class="small-text">')
					.attr('min', kind === 'adults' ? 1 : 0)
					.attr('name', 'nightly[' + date + '][' + kind + ']')
					.attr('data-date', date).attr('data-kind', kind)
					.attr('placeholder', kind === 'adults' ? baseA : baseK)
					.val(o[kind] && o[kind] !== (kind === 'adults' ? baseA : baseK) ? o[kind] : '');
				$tr.append($('<td></td>').append($in));
			});
			$body.append($tr);
		});
		$table.append($body);
		$wrap.empty().append($table);
		updateNightlyHint();
	}

	function updateNightlyHint() {
		const changed = $('#wpbs-nightly-table input').filter(function() { return this.value !== ''; }).length;
		$('#wpbs-nightly-hint').text(changed ? '(' + changed + ')' : '');
	}

	$(document).on('input', '#wpbs-nightly-table input', function() {
		const date = this.getAttribute('data-date');
		nightlyOverrides[date] = nightlyOverrides[date] || {};
		nightlyOverrides[date][this.getAttribute('data-kind')] = this.value;
		updateNightlyHint();
	});
	$(document).on('change', '#wpbs-f-check_in, #wpbs-f-check_out, #wpbs-f-adults, #wpbs-f-kids', buildNightly);

	function renderHistory(history) {
		const $list = $('#wpbs-history-list');
		$list.empty();
		if (!history || !history.length) {
			$list.append($('<p class="description"></p>').text(wpbsAdmin.i18n.noHistory));
			return;
		}
		history.forEach(function(rev) {
			const $rev = $('<div class="wpbs-history-rev"></div>');
			$rev.append($('<div class="wpbs-history-meta"></div>')
				.text(rev.changed_at + ' · ' + rev.changed_by));
			const $ul = $('<ul></ul>');
			rev.items.forEach(function(it) {
				const $li = $('<li></li>');
				$li.append($('<strong></strong>').text(it.label + ': '));
				$li.append($('<span class="wpbs-h-from"></span>').text(it.from));
				$li.append(document.createTextNode(' → '));
				$li.append($('<span class="wpbs-h-to"></span>').text(it.to));
				$ul.append($li);
			});
			$rev.append($ul);
			$list.append($rev);
		});
	}

	function openModal() {
		$('#wpbs-modal').css('display', 'block').attr('aria-hidden', 'false');
	}

	function closeModal() {
		$('#wpbs-modal').css('display', 'none').attr('aria-hidden', 'true');
	}

	function recalcPrice() {
		// Night by night: a corrected number where one was entered, else the booked one.
		const $inputs = $('#wpbs-nightly-table input');
		let adultNights = 0;
		let kidNights = 0;
		if ($inputs.length) {
			$inputs.each(function() {
				const n = parseInt(this.value !== '' ? this.value : this.getAttribute('placeholder'), 10) || 0;
				if (this.getAttribute('data-kind') === 'adults') { adultNights += n; } else { kidNights += n; }
			});
		} else {
			adultNights = parseInt($('#wpbs-f-adults').val(), 10) || 0;
			kidNights = parseInt($('#wpbs-f-kids').val(), 10) || 0;
		}
		const price = adultNights * (wpbsAdmin.priceAdult || 0) + kidNights * (wpbsAdmin.priceKid || 0);
		$('#wpbs-f-total_price').val(price.toFixed(2));
	}

	function sendReminder() {
		const id = $('#wpbs-f-id').val();
		if (!id) { return; }
		const $msg = $('#wpbs-edit-msg');
		const $btn = $('#wpbs-send-reminder');
		$btn.prop('disabled', true);
		$msg.css('color', '#666').text(wpbsAdmin.i18n.sending);
		$.ajax({
			url: wpbsAdmin.ajaxUrl,
			type: 'POST',
			data: { action: 'wpbsl_send_payment_reminder', nonce: wpbsAdmin.nonce, id: id },
			success: function(response) {
				const ok = response.success;
				$msg.css('color', ok ? '#00a32a' : '#d63638')
					.text((response.data && response.data.message) || wpbsAdmin.i18n.genericError);
			},
			error: function() { $msg.css('color', '#d63638').text(wpbsAdmin.i18n.genericError); },
			complete: function() { $btn.prop('disabled', false); }
		});
	}

	function saveBooking(e) {
		e.preventDefault();
		const $msg = $('#wpbs-edit-msg');
		$msg.css('color', '#666').text(wpbsAdmin.i18n.saving);
		$.ajax({
			url: wpbsAdmin.ajaxUrl,
			type: 'POST',
			data: $('#wpbs-edit-form').serialize() + '&action=wpbsl_update_booking&nonce=' + encodeURIComponent(wpbsAdmin.nonce),
			success: function(response) {
				if (response.success) {
					$msg.css('color', '#00a32a').text(response.data.message);
					renderHistory(response.data.history);
					setTimeout(function() { window.location.reload(); }, 700);
				} else {
					$msg.css('color', '#d63638').text((response.data && response.data.message) || wpbsAdmin.i18n.genericError);
				}
			},
			error: function() { $msg.css('color', '#d63638').text(wpbsAdmin.i18n.genericError); }
		});
	}

	/**
	 * Handle booking deletion
	 */
	function handleDeleteBooking(e) {
		e.preventDefault();

		if (!confirm(wpbsAdmin.i18n.confirmDelete)) {
			return;
		}

		const link = $(this);
		const bookingId = link.data('id');
		const row = link.closest('tr');

		$.ajax({
			url: wpbsAdmin.ajaxUrl,
			type: 'POST',
			data: {
				action: 'wpbsl_delete_booking',
				nonce: wpbsAdmin.nonce,
				id: bookingId
			},
			success: function(response) {
				if (response.success) {
					row.fadeOut(300, function() {
						$(this).remove();
					});
				} else {
					alert(response.data.message || wpbsAdmin.i18n.deleteFailed);
				}
			},
			error: function() {
				alert(wpbsAdmin.i18n.genericError);
			}
		});
	}

	/**
	 * Handle booking view
	 */
	function handleViewBooking(e) {
		e.preventDefault();
		const bookingId = $(this).data('id');
		viewBookingDetails(bookingId);
	}


	/**
	 * Settings > Email: "Send test email" button.
	 */
	$(document).on('click', '#wpbs-send-test-email', function() {
		var btn = this;
		var i18n = (window.wpbsAdmin && wpbsAdmin.i18n) || {};
		var out = document.getElementById('wpbs-test-email-result');
		var to = document.getElementById('wpbsl_test_email_to').value;
		btn.disabled = true;
		out.style.color = '#666';
		out.textContent = i18n.sending;
		$.post(wpbsAdmin.ajaxUrl, {
			action: 'wpbsl_send_test_email',
			nonce: btn.getAttribute('data-nonce'),
			email: to
		}).done(function(res) {
			out.style.color = res.success ? '#0a7d28' : '#b32d2e';
			out.textContent = (res.data && res.data.message) ? res.data.message : '';
		}).fail(function() {
			out.style.color = '#b32d2e';
			out.textContent = i18n.requestFailed;
		}).always(function() {
			btn.disabled = false;
		});
	});

	/**
	 * Settings > Email: send one template with an example booking.
	 */
	$(document).on('click', '#wpbs-send-preview', function() {
		var btn = this;
		var i18n = (window.wpbsAdmin && wpbsAdmin.i18n) || {};
		var out = document.getElementById('wpbs-preview-result');
		btn.disabled = true;
		out.style.color = '#666';
		out.textContent = i18n.sending;
		$.post(wpbsAdmin.ajaxUrl, {
			action: 'wpbsl_send_preview',
			nonce: btn.getAttribute('data-nonce'),
			email: document.getElementById('wpbsl_test_email_to').value,
			type: document.getElementById('wpbsl_preview_type').value
		}).done(function(res) {
			out.style.color = res.success ? '#0a7d28' : '#b32d2e';
			out.textContent = (res.data && res.data.message) ? res.data.message : '';
		}).fail(function() {
			out.style.color = '#b32d2e';
			out.textContent = i18n.requestFailed;
		}).always(function() {
			btn.disabled = false;
		});
	});

	/**
	 * Settings > Email Templates: pick attachments from the media library.
	 */
	$(document).on('click', '.wpbs-pick-files', function(e) {
		e.preventDefault();
		if (!window.wp || !wp.media) { return; }
		var i18n = (window.wpbsAdmin && wpbsAdmin.i18n) || {};
		var target = document.getElementById(this.getAttribute('data-target'));
		if (!target) { return; }
		var frame = wp.media({
			title: i18n.pickFiles,
			button: { text: i18n.useFiles },
			multiple: true
		});
		frame.on('select', function() {
			var urls = target.value.split(/\r?\n/).filter(Boolean);
			frame.state().get('selection').each(function(file) {
				var url = file.get('url');
				if (url && urls.indexOf(url) === -1) { urls.push(url); }
			});
			target.value = urls.join('\n');
		});
		frame.open();
	});

})(jQuery);

