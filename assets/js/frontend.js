/**
 * Frontend JavaScript for WP Booking Simple
 */

(function($) {
	'use strict';

	// Localized by wp_localize_script(). Fall back to an empty object so a
	// page that loads this file without it (cache/optimiser plugins that
	// strip inline data) degrades instead of throwing a ReferenceError.
	var wpbsFrontend = window.wpbsFrontend || { i18n: {}, config: {} };
	wpbsFrontend.i18n = wpbsFrontend.i18n || {};

	/**
	 * Run one setup step without letting an error in it stop the others
	 * (or any other script on the page).
	 */
	function safely(step) {
		try {
			step();
		} catch (err) {
			if (window.console && console.error) {
				console.error('WP Booking Simple:', err);
			}
		}
	}

	$(document).ready(function() {
		init();

		// Delegated, so the handlers also cover a form or button that a page
		// builder renders after load (Elementor editor, popups, tabs).
		$(document).on('submit', '#wpbs-booking-form', handleFormSubmit);
		$(document).on('input change', '#wpbs-booking-form .wpbs-invalid', function() { clearFieldError($(this)); });
		$(document).on('change', '#wpbs-check-in, #wpbs-check-out', handleDateChange);
		// While typing, not only when the field is left.
		$(document).on('input change', '#wpbs-adults, .wpbs-children', function() {
			clearTimeout(priceTimer);
			priceTimer = setTimeout(calculatePrice, 300);
		});
		$(document).on('click', '.wpbs-cancel-booking', handleCancelBooking);
		$(document).on('input change', '.wpbs-nights-form input', updateNightsPrice);
		$(document).on('submit', '.wpbs-nights-form', handleNightsSubmit);
	});

	/**
	 * Initialise every booking component on the page. Idempotent: components
	 * that are already set up are skipped, so it is safe to call again after
	 * new markup appears.
	 */
	function init() {
		safely(initDatePicker);
		safely(initAvailabilityCalendar);
		safely(initQrPayment);
		safely(initTips);
	}

	window.wpbsInit = init;

	// When the form was shown; sent along so instant (automated) submissions can be refused.
	var shownAt = Date.now();

	/**
	 * $.ajax with one automatic retry when the security token has expired
	 * (page served from a cache for longer than a token lives): fetch a fresh
	 * token, then send the request again. opts.data may be a function so the
	 * retry picks up the new token.
	 */
	function ajaxWithNonce(opts, retried) {
		var settings = $.extend({}, opts);
		settings.data = typeof opts.data === 'function' ? opts.data() : opts.data;
		settings.error = function(xhr) {
			if (!retried && xhr && xhr.status === 403) {
				return; // handled in complete: refresh the token and retry
			}
			if (opts.error) { opts.error.apply(this, arguments); }
		};
		settings.complete = function(xhr) {
			var ctx = this;
			var finish = function() {
				if (opts.complete) { opts.complete.call(ctx, xhr); }
			};
			if (retried || !xhr || xhr.status !== 403) {
				finish();
				return;
			}
			$.post(wpbsFrontend.ajaxUrl, { action: 'wpbsl_refresh_nonce' }).done(function(r) {
				if (r && r.success && r.data && r.data.nonce) {
					wpbsFrontend.nonce = r.data.nonce;
					ajaxWithNonce(opts, true);
				} else {
					if (opts.error) { opts.error(xhr); }
					finish();
				}
			}).fail(function() {
				if (opts.error) { opts.error(xhr); }
				finish();
			});
		};
		return $.ajax(settings);
	}

	// Elementor renders widgets again whenever a setting changes in the editor.
	function hookElementor() {
		['wpbs-booking-form', 'wpbs-booking-calendar'].forEach(function(name) {
			window.elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', init);
		});
	}
	if (window.elementorFrontend && window.elementorFrontend.hooks) {
		hookElementor();
	} else {
		$(window).on('elementor/frontend/init', hookElementor);
	}

	/**
	 * Initialize Flatpickr date picker
	 */
	function initDatePicker() {
		if (typeof flatpickr === 'undefined') {
			return;
		}

		// Weeks start on Monday; month and weekday names follow the site language.
		flatpickr.l10ns.default.firstDayOfWeek = 1;
		const siteLocale = ((wpbsFrontend && wpbsFrontend.config && wpbsFrontend.config.locale) || 'en').toLowerCase();
		if (siteLocale.indexOf('de') === 0) {
			flatpickr.localize({
				firstDayOfWeek: 1,
				weekdays: {
					shorthand: ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'],
					longhand: ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag']
				},
				months: {
					shorthand: ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'],
					longhand: ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember']
				},
				rangeSeparator: ' bis ',
				weekAbbreviation: 'KW',
				scrollTitle: 'Zum Ändern scrollen',
				toggleTitle: 'Zum Umschalten klicken',
				time_24hr: true
			});
		}

		const checkInInput = document.getElementById('wpbs-check-in');
		const checkOutInput = document.getElementById('wpbs-check-out');

		if (!checkInInput || !checkOutInput || checkInInput._flatpickr) {
			return;
		}

		// Get unavailable dates from server
		const unavailableDates = getUnavailableDates();

		// Booking rules from the server (with safe fallbacks).
		const cfg = (wpbsFrontend && wpbsFrontend.config) || {};
		const minNights = parseInt(cfg.minNights, 10) || 1;
		const maxNights = parseInt(cfg.maxNights, 10) || 0;
		const minAdvanceDays = parseInt(cfg.minAdvanceDays, 10) || 0;
		const maxAdvanceDays = parseInt(cfg.maxAdvanceDays, 10) || 0;

		const addDays = (date, days) => {
			const d = new Date(date);
			d.setDate(d.getDate() + days);
			return d;
		};

		const earliestCheckIn = addDays(new Date(), minAdvanceDays);
		const latestCheckIn = maxAdvanceDays > 0 ? addDays(new Date(), maxAdvanceDays) : undefined;

		// Show half days in the pickers, like in the calendar.
		const markHalves = function(selectedDates, dateStr, instance, dayElem) {
			const halves = bookedHalves(dayElem.dateObj);
			dayElem.classList.toggle('wpbs-am-booked', halves.am);
			dayElem.classList.toggle('wpbs-pm-booked', halves.pm);
			dayElem.classList.toggle('wpbs-unavailable-date', halves.am && halves.pm);
			const soon = instance.element === checkInInput && dayElem.classList.contains('flatpickr-disabled');
			const tip = halves.am || halves.pm || soon ? dayTip(dayElem.dateObj) : null;
			if (tip) { setTip(dayElem, tip); }
		};

		// Tag our pickers so the plugin's styles never restyle another
		// plugin's flatpickr calendars (they are appended to <body>).
		const markCalendar = function(selectedDates, dateStr, instance) {
			instance.calendarContainer.classList.add('wpbs-flatpickr');
		};

		const checkInPicker = flatpickr(checkInInput, {
			onReady: markCalendar,
			minDate: earliestCheckIn,
			maxDate: latestCheckIn,
			dateFormat: 'Y-m-d',
			disable: unavailableDates,
			onDayCreate: markHalves,
			onChange: function(selectedDates) {
				if (selectedDates.length) {
					const checkIn = selectedDates[0];
					// Check-out must be at least the minimum number of nights later.
					checkOutPicker.set('minDate', addDays(checkIn, minNights));
					let last;
					if (maxNights > 0) {
						last = addDays(checkIn, maxNights);
					} else if (latestCheckIn) {
						last = addDays(latestCheckIn, 1);
					}
					// The next guests' day of arrival is the last possible departure.
					const next = unavailableDates.filter(function(d) { return d >= toYmd(checkIn); }).sort()[0];
					if (next && (!last || next < toYmd(last))) { last = next; }
					checkOutPicker.set('maxDate', last);
					handleDateChange();
				}
			}
		});

		const checkOutPicker = flatpickr(checkOutInput, {
			onReady: markCalendar,
			minDate: addDays(earliestCheckIn, minNights),
			maxDate: latestCheckIn ? addDays(latestCheckIn, 1) : undefined,
			dateFormat: 'Y-m-d',
			// Leaving in the morning only needs the night before to be free.
			disable: [function(date) { return bookedHalves(date).am; }],
			onDayCreate: markHalves,
			onChange: function() {
				handleDateChange();
			}
		});
	}

	/** Base64 → UTF-8 string (with a Latin-1 fallback). */
	function decodeQrPayload(b64) {
		try {
			return decodeURIComponent(escape(window.atob(b64)));
		} catch (e) {
			try { return window.atob(b64); } catch (e2) { return ''; }
		}
	}

	/**
	 * Draw a Swiss QR-bill payment code (with the Swiss cross in the centre)
	 * into the given element. The guest scans it with TWINT or any Swiss
	 * banking app to pay.
	 */
	function renderSwissQr(box, payload) {
		if (!box || typeof WPBSLQRCode === 'undefined' || !payload) {
			return;
		}

		// errorCorrectLevel 0 = M, required by the Swiss QR-bill; typeNumber 0 = auto.
		const qr = new WPBSLQRCode(0, 0);
		qr.addData(payload);
		qr.make();

		const count = qr.getModuleCount();
		const cell = 6;
		const margin = cell * 4;
		const size = count * cell + margin * 2;

		const canvas = document.createElement('canvas');
		canvas.width = size;
		canvas.height = size;
		canvas.setAttribute('role', 'img');
		const ctx = canvas.getContext('2d');
		ctx.fillStyle = '#ffffff';
		ctx.fillRect(0, 0, size, size);
		ctx.fillStyle = '#000000';
		for (let r = 0; r < count; r++) {
			for (let c = 0; c < count; c++) {
				if (qr.isDark(r, c)) {
					ctx.fillRect(margin + c * cell, margin + r * cell, cell, cell);
				}
			}
		}

		// Swiss cross in the centre (white cross on a black square with a white border).
		const center = size / 2;
		const sq = Math.round(size * 0.14);
		const bx = Math.round(center - sq / 2);
		ctx.fillStyle = '#ffffff';
		ctx.fillRect(bx - 3, bx - 3, sq + 6, sq + 6);
		ctx.fillStyle = '#000000';
		ctx.fillRect(bx, bx, sq, sq);
		ctx.fillStyle = '#ffffff';
		const arm = Math.round(sq * 0.19);
		const armLen = Math.round(sq * 0.62);
		ctx.fillRect(Math.round(center - arm / 2), Math.round(center - armLen / 2), arm, armLen);
		ctx.fillRect(Math.round(center - armLen / 2), Math.round(center - arm / 2), armLen, arm);

		box.innerHTML = '';
		box.appendChild(canvas);
	}

	/** Manage-page QR (rendered from the #wpbs-qr data-payload). */
	function initQrPayment() {
		const box = document.getElementById('wpbs-qr');
		if (box && box.getAttribute('data-payload') && !box.dataset.wpbsReady) {
			box.dataset.wpbsReady = '1';
			renderSwissQr(box, decodeQrPayload(box.getAttribute('data-payload')));
		}
	}

	/**
	 * Build the checkout payment panel (QR + bank details + optional TWINT
	 * pay link) from the payment context returned by the booking submission.
	 */
	function buildPaymentPanel(p) {
		const i18n = (wpbsFrontend && wpbsFrontend.i18n) || {};
		const row = function (label, value) {
			return $('<div></div>').append($('<dt></dt>').text(label), $('<dd></dd>').text(value));
		};

		const wrap = $('<div class="wpbs-qr-pay"></div>');
		wrap.append($('<h3></h3>').text(i18n.payTitle));
		if (p.qr_payload) {
			wrap.append($('<p></p>').text(i18n.payIntro));
			wrap.append($('<div class="wpbs-qr"></div>'));
		}

		const info = $('<dl class="wpbs-qr-info"></dl>');
		info.append(row(i18n.labelAmount, p.amount));
		if (p.name) { info.append(row(i18n.labelName, p.name)); }
		if (p.bank) { info.append(row(i18n.labelBank, p.bank)); }
		info.append(row(i18n.labelIban, p.iban), row(i18n.labelReference, p.reference));
		wrap.append(info);

		if (p.paylink) {
			wrap.append(
				$('<a class="wpbs-twint-btn" target="_blank" rel="noopener noreferrer"></a>')
					.attr('href', p.paylink)
					.text(i18n.payWithTwint)
			);
		}
		return wrap;
	}

	/**
	 * Booked dates (Y-m-d) provided by the server, disabled in the picker.
	 */
	function getUnavailableDates() {
		return (wpbsFrontend && wpbsFrontend.unavailableDates) || [];
	}

	/** Date → Y-m-d in the visitor's time zone. */
	function toYmd(d) {
		return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
	}

	/**
	 * Which halves of a day are taken. A booked night starts in the afternoon
	 * of its date and ends in the morning of the next one.
	 */
	function bookedHalves(date) {
		const nights = getUnavailableDates();
		const before = new Date(date.getFullYear(), date.getMonth(), date.getDate() - 1);
		return { am: nights.indexOf(toYmd(before)) !== -1, pm: nights.indexOf(toYmd(date)) !== -1 };
	}

	/** What a day means for the guest: [text, whether it is just a free day]. */
	function dayTip(date) {
		const i18n = wpbsFrontend.i18n || {};
		const halves = bookedHalves(date);
		const day = toYmd(date);
		const now = new Date();
		const today = toYmd(now);
		const first = new Date(now.getFullYear(), now.getMonth(), now.getDate() + (parseInt((wpbsFrontend.config || {}).minAdvanceDays, 10) || 0));

		// Who is staying, if the site shows that; on a change-over day both.
		const who = (wpbsFrontend.stays || []).filter(function(s) {
			return s[2] && s[0] <= day && day <= s[1];
		}).sort(function(a, b) { return a[0] < b[0] ? -1 : 1; }).map(function(s) { return s[2]; });
		const withWho = function(text) { return [who.concat(text).join('\n\n')]; };

		if (day < today) { return who.length ? withWho([]) : [i18n.tipPast]; }
		if (halves.am && halves.pm) { return who.length ? withWho([]) : [i18n.tipBooked]; }
		if (halves.pm) { return withWho(i18n.tipDeparture); }
		if (day < toYmd(first)) { return withWho(i18n.tipSoon); }
		return halves.am ? withWho(i18n.tipArrival) : [i18n.tipAvailable, true];
	}

	function setTip(el, tip) {
		el.setAttribute('data-wpbs-tip', tip[0] || '');
		el.setAttribute('aria-description', tip[0] || '');
		if (tip[1]) { el.setAttribute('data-wpbs-free', ''); }
	}

	/**
	 * Hints on the days: on hover with a mouse, on tap with a finger (the
	 * browser's own tooltips never show on a phone).
	 */
	function initTips() {
		if (document.querySelector('.wpbs-tip')) { return; }
		const box = document.createElement('div');
		box.className = 'wpbs-tip';
		box.hidden = true;
		document.body.appendChild(box);
		let timer = 0;

		const hide = function() { box.hidden = true; };
		const show = function(e, touch) {
			const el = e.target.closest ? e.target.closest('[data-wpbs-tip]') : null;
			clearTimeout(timer);
			if (!el || !el.dataset.wpbsTip || (touch && el.hasAttribute('data-wpbs-free'))) { hide(); return; }
			box.textContent = '';
			el.dataset.wpbsTip.split('\n\n').forEach(function(text) {
				const part = document.createElement('div');
				part.textContent = text;
				if (text.indexOf('\n') !== -1) { part.className = 'wpbs-tip-stay'; }
				box.appendChild(part);
			});
			box.hidden = false;
			const day = el.getBoundingClientRect();
			const left = day.left + (day.width - box.offsetWidth) / 2;
			const above = day.top - box.offsetHeight - 6;
			box.style.left = Math.max(8, Math.min(left, document.documentElement.clientWidth - box.offsetWidth - 8)) + 'px';
			box.style.top = (above > 8 ? above : day.bottom + 6) + 'px';
			if (touch) { timer = setTimeout(hide, 5000); }
		};

		document.addEventListener('pointerover', function(e) { if (e.pointerType === 'mouse') { show(e, false); } });
		document.addEventListener('pointerup', function(e) { if (e.pointerType !== 'mouse') { show(e, true); } }, true);
		window.addEventListener('scroll', hide, true);
	}

	/**
	 * Turn the availability calendar into an interactive date selector:
	 * click a check-in day, then a check-out day, and the stay is highlighted
	 * and pushed into the booking form (booked/past days can't be selected).
	 */
	function initAvailabilityCalendar() {
		if (typeof FullCalendar === 'undefined') {
			return;
		}
		// Support any number of calendars on a page (shortcode, block, widget).
		document.querySelectorAll('.wpbs-calendar-shortcode').forEach(initOneCalendar);
	}

	/**
	 * Build one interactive availability calendar in the given element.
	 */
	function initOneCalendar(calendarEl) {
		if (!calendarEl || calendarEl.dataset.wpbsReady) {
			return;
		}
		calendarEl.dataset.wpbsReady = '1';

		const unavailableDates = getUnavailableDates();
		const cfg = (wpbsFrontend && wpbsFrontend.config) || {};
		const minNights = parseInt(cfg.minNights, 10) || 1;
		const ymd = toYmd;
		// The visitor's own date, not UTC (which is yesterday just after midnight).
		const todayStr = ymd(new Date());
		const addDays = function(str, n) {
			const d = new Date(str + 'T00:00:00');
			d.setDate(d.getDate() + n);
			return ymd(d);
		};
		// True when a booked night lies in [from, to) — blocks selecting across a booking.
		const rangeHasBooked = function(from, to) {
			for (let d = from; d < to; d = addDays(d, 1)) {
				if (unavailableDates.indexOf(d) !== -1) { return true; }
			}
			return false;
		};
		// Push a date into the form's flatpickr-backed field (triggers price/availability).
		const setFormDate = function(id, dateStr) {
			const el = document.getElementById(id);
			if (!el) { return; }
			if (el._flatpickr) { el._flatpickr.setDate(dateStr || '', true); }
			else { el.value = dateStr || ''; $(el).trigger('change'); }
		};
		// Highlight the chosen stay (check-in … check-out) on the calendar.
		const paintRange = function() {
			const ci = (document.getElementById('wpbs-check-in') || {}).value || '';
			const co = (document.getElementById('wpbs-check-out') || {}).value || '';
			calendarEl.querySelectorAll('.fc-daygrid-day').forEach(function(cell) {
				const d = cell.getAttribute('data-date');
				cell.classList.toggle('wpbs-selected-range', !!(ci && co && d > ci && d < co));
				cell.classList.toggle('wpbs-selected-in', !!(ci && d === ci));
				cell.classList.toggle('wpbs-selected-out', !!(co && d === co));
				cell.classList.toggle('wpbs-selected-edge', !!(d === ci || (co && d === co)));
			});
		};

		const historyMonths = parseInt(calendarEl.dataset.history, 10);
		const validRange = {};
		if (historyMonths >= 0) {
			const from = new Date();
			from.setDate(1);
			from.setMonth(from.getMonth() - historyMonths);
			validRange.start = ymd(from);
		}
		const months = Math.min(3, Math.max(1, parseInt(calendarEl.dataset.months, 10) || 1));
		const firstDay = parseInt(calendarEl.dataset.firstDay, 10);
		// Keep the month list on the month that is shown.
		let jump = null;
		const syncJump = function() {
			if (!jump) { return; }
			const shown = calendar.view.currentStart;
			jump.value = ymd(new Date(shown.getFullYear(), shown.getMonth(), 1));
		};
		const calendar = new FullCalendar.Calendar(calendarEl, {
			initialView: months > 1 ? 'wpbsMulti' : 'dayGridMonth',
			views: {
				wpbsMulti: { type: 'multiMonth', duration: { months: months }, multiMonthMaxColumns: months }
			},
			locale: (cfg.locale || 'en'),
			validRange: validRange,
			firstDay: isNaN(firstDay) ? 1 : firstDay,
			titleFormat: { month: window.innerWidth < 600 ? 'short' : 'long', year: 'numeric' },
			headerToolbar: calendarEl.dataset.navigation === '0' ? false : { left: 'prev', center: 'title', right: 'next' },
			// Only the days of the month itself, and only the weeks it has.
			fixedWeekCount: false,
			showNonCurrentDates: false,
			height: 'auto',
			events: function(fetchInfo, successCallback, failureCallback) {
				ajaxWithNonce({
					url: wpbsFrontend.ajaxUrl,
					type: 'GET',
					data: function() {
						return {
							action: 'wpbsl_get_calendar_availability',
							nonce: wpbsFrontend.nonce,
							start: fetchInfo.startStr,
							end: fetchInfo.endStr
						};
					},
					success: function(response) {
						if (response.success) { successCallback(response.data); }
						else { failureCallback(); }
					},
					error: function() { failureCallback(); }
				});
			},
			dayCellClassNames: function(arg) {
				const dateStr = ymd(arg.date);
				const classes = [];
				const halves = bookedHalves(arg.date);
				if (halves.am) { classes.push('wpbs-am-booked'); }
				if (halves.pm) { classes.push('wpbs-pm-booked'); }
				if (halves.am && halves.pm) { classes.push('wpbs-unavailable-date'); }
				if (dateStr < todayStr) { classes.push('wpbs-past-date'); }
				return classes;
			},
			dayCellDidMount: function(arg) {
				if (!arg.el) { return; }
				setTip(arg.el, dayTip(arg.date));
			},
			dateClick: function(info) {
				const dateStr = info.dateStr;
				const ci = (document.getElementById('wpbs-check-in') || {}).value || '';
				const co = (document.getElementById('wpbs-check-out') || {}).value || '';
				if (dateStr < todayStr) { return; }

				// Taken from the afternoon on: fine to leave, but not to arrive.
				if (unavailableDates.indexOf(dateStr) !== -1
					&& (!ci || co || rangeHasBooked(ci, dateStr) || dateStr < addDays(ci, minNights))) { return; }

				if (!ci || (ci && co) || dateStr <= ci) {
					// Begin a new selection.
					setFormDate('wpbs-check-in', dateStr);
					setFormDate('wpbs-check-out', '');
				} else if (rangeHasBooked(ci, dateStr) || dateStr < addDays(ci, minNights)) {
					// Can't complete here (booking in the way, or too short) — restart.
					setFormDate('wpbs-check-in', dateStr);
					setFormDate('wpbs-check-out', '');
				} else {
					setFormDate('wpbs-check-out', dateStr);
				}
				paintRange();
			},
			datesSet: function() { paintRange(); syncJump(); },
			eventDisplay: 'background',
			// Booked days use the plugin colour, which follows the theme palette.
			eventBackgroundColor: 'var(--wpbs-booked, #8B0000)',
			eventBorderColor: 'var(--wpbs-booked, #8B0000)'
		});
		calendar.render();

		// Optional month jump list ("dropdown"), like WP Booking System's.
		if (calendarEl.dataset.dropdown === '1') {
			const select = document.createElement('select');
			select.className = 'wpbs-calendar-jump';
			select.setAttribute('aria-label', (wpbsFrontend.i18n && wpbsFrontend.i18n.jumpToMonth) || '');
			const now = new Date();
			const back = parseInt(calendarEl.dataset.history, 10);
			const first = new Date(now.getFullYear(), now.getMonth() - (back > 0 ? back : 0), 1);
			const fmt = new Intl.DateTimeFormat(cfg.locale || undefined, { month: 'long', year: 'numeric' });
			for (let i = 0; i < 24 + (back > 0 ? back : 0); i++) {
				const d = new Date(first.getFullYear(), first.getMonth() + i, 1);
				const opt = document.createElement('option');
				opt.value = ymd(d);
				opt.textContent = fmt.format(d);
				select.appendChild(opt);
			}
			select.addEventListener('change', function() { calendar.gotoDate(select.value); });
			// The list takes the place of the month title between the arrows.
			const box = document.createElement('div');
			box.className = 'wpbs-calendar-box' + (calendarEl.dataset.navigation === '0' ? '' : ' wpbs-has-jump');
			calendarEl.parentNode.insertBefore(box, calendarEl);
			box.appendChild(select);
			box.appendChild(calendarEl);
			calendar.updateSize();
			jump = select;
			syncJump();
		}
	}

	/**
	 * Handle date change
	 */
	function handleDateChange() {
		const checkIn = $('#wpbs-check-in').val();
		const checkOut = $('#wpbs-check-out').val();

		if (checkIn && checkOut) {
			// Validate dates
			if (new Date(checkOut) <= new Date(checkIn)) {
				showMessage('error', wpbsFrontend.i18n.invalidDates);
				$('#wpbs-price-summary').hide();
				return;
			}

			// Check availability
			checkAvailability(checkIn, checkOut);
			
			// Calculate price
			calculatePrice();
		} else {
			$('#wpbs-price-summary').hide();
		}
	}

	/**
	 * Check availability
	 */
	function checkAvailability(checkIn, checkOut) {
		ajaxWithNonce({
			url: wpbsFrontend.ajaxUrl,
			type: 'POST',
			data: function() {
				return {
					action: 'wpbsl_check_availability',
					nonce: wpbsFrontend.nonce,
					check_in: checkIn,
					check_out: checkOut
				};
			},
			success: function(response) {
				if (response.success) {
					if (!response.data.available) {
						showMessage('error', wpbsFrontend.i18n.unavailable);
					}
				}
			}
		});
	}

	let priceTimer = 0;
	let priceRequest = 0;

	/**
	 * Calculate price. Only the answer to the latest request is shown.
	 */
	function calculatePrice() {
		const request = ++priceRequest;
		const checkIn = $('#wpbs-check-in').val();
		const checkOut = $('#wpbs-check-out').val();
		const adults = parseInt($('#wpbs-adults').val()) || 1;
		const children = {};
		$('.wpbs-children').each(function() { children[this.getAttribute('data-group')] = parseInt(this.value, 10) || 0; });

		if (!checkIn || !checkOut) {
			$('#wpbs-price-summary').hide();
			return;
		}

		if (new Date(checkOut) <= new Date(checkIn)) {
			$('#wpbs-price-summary').hide();
			return;
		}

		ajaxWithNonce({
			url: wpbsFrontend.ajaxUrl,
			type: 'POST',
			data: function() {
				return {
					action: 'wpbsl_calculate_price',
					nonce: wpbsFrontend.nonce,
					check_in: checkIn,
					check_out: checkOut,
					adults: adults,
					children: children
				};
			},
			beforeSend: function() {
				$('#wpbs-total-price').text(wpbsFrontend.i18n.calculating);
				$('#wpbs-price-summary').show();
			},
			success: function(response) {
				if (request !== priceRequest) { return; }
				if (response.success) {
					$('#wpbs-total-price').text(response.data.formatted);
					$('#wpbs-price-summary').show();
				} else {
					showMessage('error', response.data.message || wpbsFrontend.i18n.priceError);
					$('#wpbs-price-summary').hide();
				}
			},
			error: function() {
				if (request !== priceRequest) { return; }
				showMessage('error', wpbsFrontend.i18n.priceFailed);
				$('#wpbs-price-summary').hide();
			}
		});
	}

	/**
	 * Label of a field without its required mark.
	 */
	function fieldLabel(group) {
		return group.children('label, legend').first().clone().children().remove().end().text().trim();
	}

	function clearFieldError(group) {
		group.removeClass('wpbs-invalid').children('.wpbs-field-error').remove();
		group.find('[aria-invalid]').removeAttr('aria-invalid aria-describedby');
	}

	/**
	 * Check the whole form at once: every field that is empty or wrong gets
	 * its own message, and the summary names them all.
	 */
	function validateForm(form) {
		const i18n = wpbsFrontend.i18n;
		const wrong = [];

		form.find('.wpbs-form-group').each(function() {
			const group = $(this);
			const field = group.find('input, select, textarea').first();
			let error = '';

			clearFieldError(group);
			if (group.data('required')) {
				error = group.find('input:checked').length ? '' : i18n.requiredOwner;
			} else if (field.prop('required') && !String(field.val() || '').trim()) {
				error = field[0].validity && field[0].validity.badInput ? i18n.badNumber : i18n.required;
			} else if (field.length && field[0].checkValidity && !field[0].checkValidity()) {
				error = field.attr('type') === 'email' ? i18n.badEmail : i18n.badNumber;
			}
			if (!error) { return; }

			const id = 'wpbs-error-' + wrong.length;
			group.addClass('wpbs-invalid').append($('<span class="wpbs-field-error"></span>').attr('id', id).text(error));
			field.attr({ 'aria-invalid': 'true', 'aria-describedby': id });
			wrong.push(group);
		});

		if (!wrong.length) {
			$('#wpbs-form-messages').hide().text('');
			return true;
		}

		$('#wpbs-form-messages').removeClass('wpbs-success').addClass('wpbs-error')
			.text(i18n.checkFields.replace('%s', function() { return wrong.map(fieldLabel).join(', '); })).show();
		$('html, body').animate({ scrollTop: wrong[0].offset().top - 120 }, 300);
		// Date fields would open their calendar over the messages.
		wrong[0].find('input, select, textarea').first().not('.wpbs-date-input').trigger('focus');
		return false;
	}

	/**
	 * Handle form submission
	 */
	function handleFormSubmit(e) {
		e.preventDefault();

		const form = $(this);
		if (!validateForm(form)) { return; }

		const submitButton = form.find('.wpbs-submit-button');
		const formData = form.serialize();

		// Store original text if not already stored
		if (!submitButton.data('original-text')) {
			submitButton.data('original-text', submitButton.text());
		}

		submitButton.prop('disabled', true).text(wpbsFrontend.i18n.submitting);

		const elapsed = Math.round((Date.now() - shownAt) / 1000);

		ajaxWithNonce({
			url: wpbsFrontend.ajaxUrl,
			type: 'POST',
			data: function() {
				return formData + '&wpbs_elapsed=' + elapsed + '&action=wpbsl_submit_booking&nonce=' + encodeURIComponent(wpbsFrontend.nonce);
			},
			success: function(response) {
				if (response.success) {
					showBookingSuccess(response.data.message, response.data.payment, response.data.manage_url);
				} else {
					showMessage('error', response.data.message || wpbsFrontend.i18n.genericError);
				}
			},
			error: function() {
				showMessage('error', wpbsFrontend.i18n.genericError);
			},
			complete: function() {
				submitButton.prop('disabled', false);
				const originalText = submitButton.data('original-text') || 'Book Now';
				submitButton.text(originalText);
			}
		});
	}

	/**
	 * Replace the booking form with a clear confirmation panel so the guest
	 * knows the request went through and isn't tempted to submit again.
	 */
	function showBookingSuccess(message, payment, manageUrl) {
		const form = $('#wpbs-booking-form');
		// Without a confirmation email the link to the booking page is shown here.
		const note = manageUrl ? wpbsFrontend.i18n.keepLink : wpbsFrontend.i18n.submittedNote;

		const panel = $('<div class="wpbs-booking-confirmation wpbs-success" role="status" tabindex="-1"></div>');
		panel.append($('<div class="wpbs-confirmation-icon" aria-hidden="true">✓</div>'));
		panel.append($('<p class="wpbs-confirmation-title"></p>').text(message));
		if (note) {
			panel.append($('<p class="wpbs-confirmation-note"></p>').text(note));
		}
		if (manageUrl) {
			panel.append($('<p class="wpbs-confirmation-note"></p>').append($('<a></a>').attr('href', manageUrl).text(wpbsFrontend.i18n.openBooking)));
		}

		// Offer payment right at checkout when configured (QR + bank details + TWINT).
		let payPanel = null;
		if (payment && payment.iban) {
			payPanel = buildPaymentPanel(payment);
			panel.append(payPanel);
		}

		const again = $('<button type="button" class="wpbs-book-another"></button>')
			.text(wpbsFrontend.i18n.bookAnother)
			.on('click', function() { window.location.reload(); });
		panel.append(again);

		form.hide().after(panel);

		// Render the QR after the panel is in the DOM.
		if (payPanel) {
			renderSwissQr(payPanel.find('.wpbs-qr')[0], decodeQrPayload(payment.qr_payload));
		}

		$('html, body').animate({ scrollTop: panel.offset().top - 100 }, 300);
	}

	/**
	 * Guest page: live total while the per-night numbers are edited.
	 */
	function updateNightsPrice() {
		const form = $(this).closest('.wpbs-nights-form');
		const min = parseFloat(form.data('min')) || 0;
		let total = 0;
		form.find('tbody tr').each(function() {
			let night = 0;
			$(this).find('input[data-price]').each(function() {
				night += (parseInt(this.value, 10) || 0) * (parseFloat(this.getAttribute('data-price')) || 0);
			});
			total += Math.max(night, min);
		});
		let text = total.toFixed(2) + ' ' + form.data('currency');
		try {
			text = new Intl.NumberFormat((wpbsFrontend.config && wpbsFrontend.config.locale) || undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(total) + ' ' + form.data('currency');
		} catch (e) { /* keep the plain format */ }
		form.find('.wpbs-nights-price').text(text);
	}

	/**
	 * Guest page: save the per-night numbers.
	 */
	function handleNightsSubmit(e) {
		e.preventDefault();
		const form = $(this);
		const button = form.find('.wpbs-nights-save');
		const box = form.find('.wpbs-nights-messages');
		const fields = form.serialize();

		button.prop('disabled', true);

		ajaxWithNonce({
			url: wpbsFrontend.ajaxUrl,
			type: 'POST',
			data: function() {
				return fields + '&action=wpbsl_guest_update_nights&token=' + encodeURIComponent(form.data('token')) + '&nonce=' + encodeURIComponent(wpbsFrontend.nonce);
			},
			success: function(response) {
				const ok = response && response.success;
				const msg = (response && response.data && response.data.message) || wpbsFrontend.i18n.genericError;
				box.removeClass('wpbs-success wpbs-error').addClass(ok ? 'wpbs-success' : 'wpbs-error').text(msg).show();
				if (ok && response.data.total) {
					// Show the updated details (total, outstanding, QR code).
					setTimeout(function() { window.location.reload(); }, 1500);
				}
			},
			error: function() {
				box.removeClass('wpbs-success').addClass('wpbs-error').text(wpbsFrontend.i18n.genericError).show();
			},
			complete: function() {
				button.prop('disabled', false);
			}
		});
	}

	/**
	 * Handle booking cancellation
	 */
	function handleCancelBooking(e) {
		e.preventDefault();

		if (!confirm(wpbsFrontend.i18n.confirmCancel)) {
			return;
		}

		const button = $(this);
		const token = button.data('token');

		button.prop('disabled', true);

		ajaxWithNonce({
			url: wpbsFrontend.ajaxUrl,
			type: 'POST',
			data: function() {
				return {
					action: 'wpbsl_cancel_booking',
					nonce: wpbsFrontend.nonce,
					token: token
				};
			},
			success: function(response) {
				if (response.success) {
					showMessage('success', response.data.message, '#wpbs-manage-messages');
					button.closest('.wpbs-booking-actions').fadeOut();
					$('.wpbs-status').removeClass('wpbs-status-confirmed wpbs-status-pending').addClass('wpbs-status-cancelled').text(wpbsFrontend.i18n.cancelled);
				} else {
					showMessage('error', response.data.message || wpbsFrontend.i18n.cancelFailed, '#wpbs-manage-messages');
				}
			},
			error: function() {
				showMessage('error', wpbsFrontend.i18n.genericError, '#wpbs-manage-messages');
			},
			complete: function() {
				button.prop('disabled', false);
			}
		});
	}

	/**
	 * Show message
	 */
	function showMessage(type, message, selector) {
		selector = selector || '#wpbs-form-messages';
		const messageEl = $(selector);
		messageEl.removeClass('wpbs-success wpbs-error').addClass('wpbs-' + type).text(message).show();
		
		// Scroll to message
		$('html, body').animate({
			scrollTop: messageEl.offset().top - 100
		}, 300);
	}

})(jQuery);

