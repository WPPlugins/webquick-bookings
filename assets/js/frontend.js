/**
 * WebQuick Bookings: front-end steps.
 * Dates -> available services -> details -> checkout.
 * No dependencies. Everything user-facing is inserted with textContent.
 */
(function () {
	'use strict';

	var boot = window.WQBK_BOOT || {};
	var root = document.querySelector('[data-wqbk-app]');
	if (!root || !boot.rest) {
		return;
	}

	/* ------------------------------------------------- hooks for add-ons */
	// Add-ons (such as WebQuick Bookings Pro) can change the checkout step without editing this file:
	//   WQBK.addFilter('checkout.rows', function (nodes, ctx) { return nodes; });    extra summary rows
	//   WQBK.addFilter('checkout.total', function (total, ctx) { return total; });   { amount, text }
	//   WQBK.addFilter('checkout.options', function (nodes, ctx) { return nodes; }); fields above the payment methods
	//   WQBK.addFilter('book.payload', function (body, ctx) { return body; });       data sent when booking
	// Call WQBK.refresh() after changing your own state so the step redraws.
	var filters = {};
	var api = window.WQBK = window.WQBK || {};
	api.addFilter = function (name, fn) {
		(filters[name] = filters[name] || []).push(fn);
	};
	api.refresh = function () {
		if (typeof render === 'function') { render(); }
	};
	function applyFilters(name, value, ctx) {
		var list = filters[name] || [];
		for (var i = 0; i < list.length; i++) {
			try { value = list[i](value, ctx); } catch (e) { /* a broken add-on must not break booking */ }
		}
		return value;
	}
	function hookContext() {
		return {
			service: state.service, checkIn: state.checkIn, checkOut: state.checkOut,
			nights: nights(), guests: state.guests, config: state.config, single: isSingle(), h: h
		};
	}

	/* ------------------------------------------------------------- helpers */

	function append(el, child) {
		if (Array.isArray(child)) {
			child.forEach(function (c) { append(el, c); });
			return;
		}
		if (child === null || child === undefined || child === false) {
			return;
		}
		el.appendChild(typeof child === 'object' ? child : document.createTextNode(String(child)));
	}

	function h(tag, attrs) {
		var el = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (k) {
				var v = attrs[k];
				if (v === null || v === undefined || v === false) {
					return;
				}
				if (k === 'class') {
					el.className = v;
				} else if (k === 'text') {
					el.textContent = v;
				} else if (k === 'value') {
					el.value = v;
				} else if (k === 'checked' || k === 'disabled' || k === 'selected') {
					el[k] = !!v;
				} else if (k.slice(0, 2) === 'on') {
					el.addEventListener(k.slice(2), v);
				} else {
					el.setAttribute(k, v === true ? '' : v);
				}
			});
		}
		for (var i = 2; i < arguments.length; i++) {
			append(el, arguments[i]);
		}
		return el;
	}

	function endpoint(path, params) {
		var u = boot.rest + path;
		if (params) {
			var q = Object.keys(params).map(function (k) {
				return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]);
			}).join('&');
			u += (u.indexOf('?') > -1 ? '&' : '?') + q;
		}
		return u;
	}

	function request(path, opts) {
		opts = opts || {};
		var init = { method: 'GET', headers: { 'Accept': 'application/json' } };
		if (opts.nonce) {
			init.headers['X-WP-Nonce'] = opts.nonce;
		}
		if (opts.body) {
			init.method = 'POST';
			init.headers['Content-Type'] = 'application/json';
			init.body = JSON.stringify(opts.body);
		}
		return fetch(endpoint(path, opts.params), init).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (data) {
				if (!res.ok) {
					throw new Error(data && data.message ? data.message : 'Something went wrong. Please try again.');
				}
				return data;
			});
		});
	}

	/* ---------------------------------------------------------------- dates */

	function pad(n) { return n < 10 ? '0' + n : '' + n; }
	function ymd(y, m, d) { return y + '-' + pad(m + 1) + '-' + pad(d); } // m is 0-based
	function parse(s) {
		var p = s.split('-');
		return { y: +p[0], m: +p[1] - 1, d: +p[2] };
	}
	function toUTC(s) {
		var p = parse(s);
		return Date.UTC(p.y, p.m, p.d);
	}
	function addDays(s, n) {
		var t = new Date(toUTC(s) + n * 86400000);
		return ymd(t.getUTCFullYear(), t.getUTCMonth(), t.getUTCDate());
	}
	function diffDays(a, b) { return Math.round((toUTC(b) - toUTC(a)) / 86400000); }
	function daysInMonth(y, m) { return new Date(Date.UTC(y, m + 1, 0)).getUTCDate(); }
	function weekday(y, m, d) { return new Date(Date.UTC(y, m, d)).getUTCDay(); }
	function monthKey(y, m) { return y + '-' + pad(m + 1); }
	function shiftMonth(v, delta) {
		var t = new Date(Date.UTC(v.y, v.m + delta, 1));
		return { y: t.getUTCFullYear(), m: t.getUTCMonth() };
	}

	function fmt(options, date) {
		options.timeZone = 'UTC';
		try {
			return new Intl.DateTimeFormat(document.documentElement.lang || undefined, options).format(date);
		} catch (e) {
			return new Intl.DateTimeFormat(undefined, options).format(date);
		}
	}
	function monthName(y, m) { return fmt({ month: 'long', year: 'numeric' }, new Date(Date.UTC(y, m, 1))); }
	function longDate(s) { return fmt({ weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }, new Date(toUTC(s))); }
	function shortDate(s) { return fmt({ day: 'numeric', month: 'short', year: 'numeric' }, new Date(toUTC(s))); }

	/* ---------------------------------------------------------------- state */

	var state = {
		step: 0, // 0 loading, 1 dates, 2 services, 3 details, 4 checkout, 5 done
		config: null,
		checkIn: '',
		checkOut: '',
		guests: 2,
		view: null,
		unavailable: {},
		loaded: {},
		results: null,
		service: null,
		details: { first_name: '', last_name: '', email: '', phone: '', notes: '', website: '', fields: {}, create_account: false },
		gateway: '',
		accept: false,
		busy: false,
		redirecting: false,
		error: '',
		done: null
	};

	function unit(n) {
		var l = state.config.labels;
		return n === 1 ? l.unit_singular : l.unit_plural;
	}

	function nights() {
		return state.checkIn && state.checkOut ? diffDays(state.checkIn, state.checkOut) : 0;
	}

	function isSingle() {
		return state.config.mode === 'single';
	}

	function guestWord(n) {
		var l = state.config.labels;
		return n === 1 ? l.guest_singular : l.guest_plural;
	}

	function lower(s) {
		return String(s || '').toLowerCase();
	}

	function cap(s) {
		s = String(s || '');
		return s.charAt(0).toUpperCase() + s.slice(1);
	}

	function rangeFree(from, to) {
		var cursor = from;
		while (cursor < to) {
			if (state.unavailable[cursor]) {
				return false;
			}
			cursor = addDays(cursor, 1);
		}
		return true;
	}

	function scrollToTop() {
		var r = root.getBoundingClientRect();
		if (r.top < 0) {
			root.scrollIntoView({ block: 'start' });
		}
	}

	function go(step) {
		state.step = step;
		state.error = '';
		render();
		scrollToTop();
	}

	/* ------------------------------------------------------ calendar loading */

	function ensureMonths() {
		var months = [state.view, shiftMonth(state.view, 1)].filter(function (v) {
			return !state.loaded[monthKey(v.y, v.m)];
		});
		if (!months.length) {
			return Promise.resolve();
		}
		var first = months[0];
		var last = months[months.length - 1];
		var after = shiftMonth(last, 1);
		months.forEach(function (v) { state.loaded[monthKey(v.y, v.m)] = true; });

		return request('calendar', {
			params: { from: ymd(first.y, first.m, 1), to: ymd(after.y, after.m, 1) }
		}).then(function (data) {
			(data.unavailable || []).forEach(function (d) { state.unavailable[d] = true; });
			if (state.step === 1) {
				render();
			}
		}).catch(function () {
			months.forEach(function (v) { delete state.loaded[monthKey(v.y, v.m)]; });
		});
	}

	/* ------------------------------------------------------------ components */

	function stepper() {
		var s = state.config.steps;
		var labels = [s.dates, s.services, s.details, s.checkout];
		return h('ol', { class: 'wqbk-steps' }, labels.map(function (label, i) {
			var n = i + 1;
			var cls = 'wqbk-step' + (n === state.step ? ' is-active' : '') + (n < state.step ? ' is-done' : '');
			return h('li', { class: cls, 'aria-current': n === state.step ? 'step' : null },
				h('span', { class: 'wqbk-step-num', text: n < state.step ? '\u2713' : String(n) }),
				h('span', { class: 'wqbk-step-label', text: label })
			);
		}));
	}

	function errorBox() {
		return state.error ? h('div', { class: 'wqbk-error', role: 'alert', text: state.error }) : null;
	}

	function backButton(step) {
		return h('button', { type: 'button', class: 'wqbk-btn wqbk-btn-ghost', onclick: function () { go(step); } }, 'Back');
	}

	function summaryBar() {
		return h('div', { class: 'wqbk-bar' },
			h('div', { class: 'wqbk-bar-text' },
				h('strong', { text: isSingle() ? shortDate(state.checkIn) : shortDate(state.checkIn) + ' to ' + shortDate(state.checkOut) }),
				h('span', { text: (isSingle() ? '' : nights() + ' ' + unit(nights()) + ', ') + state.guests + ' ' + guestWord(state.guests) })
			),
			h('button', { type: 'button', class: 'wqbk-link', onclick: function () { go(1); } }, isSingle() ? 'Change date' : 'Change dates')
		);
	}

	/* ---------------------------------------------------------- step 1: dates */

	function dayButton(date) {
		var today = state.config.today;
		var single = isSingle();
		var past = date < (state.config.min_date || today);
		var beyond = !!state.config.max_date && date > state.config.max_date;
		var unavailable = !!state.unavailable[date];
		var isStart = date === state.checkIn;
		var isEnd = !single && date === state.checkOut;
		var inRange = !single && state.checkIn && state.checkOut && date > state.checkIn && date < state.checkOut;
		var canStart = !past && !beyond && !unavailable;
		var canEnd = !single && !!state.checkIn && !state.checkOut && date > state.checkIn && !past && !beyond && rangeFree(state.checkIn, date);
		var disabled = !(canStart || canEnd);

		var cls = 'wqbk-day';
		if (disabled && unavailable && !past && !beyond) { cls += ' is-unavailable'; }
		if (past || beyond) { cls += ' is-past'; }
		if (date === today) { cls += ' is-today'; }
		if (isStart) { cls += ' is-start'; }
		if (isEnd) { cls += ' is-end'; }
		if (inRange) { cls += ' is-range'; }
		if (isStart && state.checkOut && !single) { cls += ' has-range'; }

		return h('button', {
			type: 'button',
			class: cls,
			disabled: disabled,
			'aria-label': longDate(date) + (disabled && unavailable && !past && !beyond ? ', unavailable' : ''),
			'aria-pressed': (isStart || isEnd) ? 'true' : 'false',
			onclick: function () { pickDate(date); }
		}, String(parse(date).d));
	}

	function pickDate(date) {
		if (isSingle()) {
			state.checkIn = date;
			state.checkOut = addDays(date, 1);
			state.error = '';
			render();
			return;
		}
		if (state.checkIn && !state.checkOut && date > state.checkIn && rangeFree(state.checkIn, date)) {
			state.checkOut = date;
		} else {
			state.checkIn = date;
			state.checkOut = '';
		}
		state.error = '';
		render();
	}

	function monthGrid(y, m) {
		var offset = (weekday(y, m, 1) + 6) % 7; // weeks start on Monday
		var grid = h('div', { class: 'wqbk-days' });

		for (var i = 0; i < 7; i++) {
			var label = fmt({ weekday: 'short' }, new Date(Date.UTC(2024, 0, 1 + i)));
			grid.appendChild(h('div', { class: 'wqbk-dow', text: label }));
		}
		for (var e = 0; e < offset; e++) {
			grid.appendChild(h('span', { class: 'wqbk-empty' }));
		}
		for (var d = 1; d <= daysInMonth(y, m); d++) {
			grid.appendChild(dayButton(ymd(y, m, d)));
		}
		return h('div', { class: 'wqbk-month' },
			h('div', { class: 'wqbk-month-title', text: monthName(y, m) }),
			grid
		);
	}

	function calendar() {
		var v = state.view;
		var next = shiftMonth(v, 1);
		var todayView = parse(state.config.min_date || state.config.today);
		var atStart = v.y === todayView.y && v.m === todayView.m;

		return h('div', { class: 'wqbk-calendar' },
			h('div', { class: 'wqbk-cal-nav' },
				h('button', {
					type: 'button', class: 'wqbk-nav', 'aria-label': 'Previous month', disabled: atStart,
					onclick: function () { state.view = shiftMonth(state.view, -1); render(); ensureMonths(); }
				}, '\u2039'),
				h('button', {
					type: 'button', class: 'wqbk-nav', 'aria-label': 'Next month',
					onclick: function () { state.view = shiftMonth(state.view, 1); render(); ensureMonths(); }
				}, '\u203A')
			),
			h('div', { class: 'wqbk-months' }, monthGrid(v.y, v.m), monthGrid(next.y, next.m))
		);
	}

	function stepDates() {
		var hint;
		var L = state.config.labels;
		if (isSingle()) {
			hint = state.checkIn ? longDate(state.checkIn) + '.' : 'Select your ' + lower(L.date) + '.';
		} else if (!state.checkIn) {
			hint = 'Select your ' + lower(L.start) + '.';
		} else if (!state.checkOut) {
			hint = 'Now select your ' + lower(L.end) + '.';
		} else {
			hint = longDate(state.checkIn) + ' to ' + longDate(state.checkOut) + ', ' + nights() + ' ' + unit(nights()) + '.';
		}

		var guests = h('select', {
			id: 'wqbk-guests',
			onchange: function (e) { state.guests = parseInt(e.target.value, 10); }
		});
		for (var g = 1; g <= state.config.max_guests; g++) {
			guests.appendChild(h('option', { value: String(g), selected: g === state.guests, text: String(g) }));
		}

		return h('section', { class: 'wqbk-panel' },
			h('h2', { class: 'wqbk-title', text: state.config.steps.dates }),
			calendar(),
			h('p', { class: 'wqbk-hint', 'aria-live': 'polite', text: hint }),
			h('div', { class: 'wqbk-field wqbk-field-inline' },
				h('label', { for: 'wqbk-guests', text: cap(state.config.labels.guest_plural) }),
				guests
			),
			errorBox(),
			h('div', { class: 'wqbk-actions' },
				h('button', {
					type: 'button', class: 'wqbk-btn', disabled: !(state.checkIn && state.checkOut) || state.busy,
					onclick: search
				}, state.busy ? 'Checking...' : 'See what is available')
			)
		);
	}

	function search() {
		state.busy = true;
		state.error = '';
		render();
		request('search', { body: { check_in: state.checkIn, check_out: state.checkOut, guests: state.guests } })
			.then(function (res) {
				state.results = res;
				state.service = null;
				state.busy = false;
				go(2);
			})
			.catch(function (err) {
				state.busy = false;
				state.error = err.message;
				render();
			});
	}

	/* ------------------------------------------------------- step 2: services */

	function serviceCard(svc) {
		return h('article', { class: 'wqbk-card' },
			svc.image ? h('img', { class: 'wqbk-card-img', src: svc.image, alt: '', loading: 'lazy' }) : null,
			h('div', { class: 'wqbk-card-body' },
				h('h3', { class: 'wqbk-card-title', text: svc.name }),
				svc.description ? h('p', { class: 'wqbk-card-desc', text: svc.description }) : null,
				h('p', { class: 'wqbk-card-meta', text: 'Up to ' + svc.max_guests + ' ' + guestWord(svc.max_guests) })
			),
			h('div', { class: 'wqbk-card-buy' },
				h('div', { class: 'wqbk-price' },
					h('strong', { text: svc.total_formatted }),
					h('span', { text: svc.rate_label })
				),
				h('button', {
					type: 'button', class: 'wqbk-btn',
					onclick: function () { state.service = svc; go(3); }
				}, 'Select')
			)
		);
	}

	function stepServices() {
		var res = state.results || { services: [], hints: [] };
		var plural = state.config.labels.service_plural.toLowerCase();

		return h('section', { class: 'wqbk-panel' },
			h('h2', { class: 'wqbk-title', text: state.config.steps.services }),
			summaryBar(),
			res.services.length
				? h('div', { class: 'wqbk-cards' }, res.services.map(serviceCard))
				: h('div', { class: 'wqbk-empty-state' },
					h('p', { text: 'No ' + plural + ' are available for ' + (isSingle() ? 'this date' : 'these dates') + ' and ' + lower(state.config.labels.guest_plural) + '.' }),
					h('button', { type: 'button', class: 'wqbk-btn', onclick: function () { go(1); } }, isSingle() ? 'Try a different date' : 'Try different dates')
				),
			res.hints && res.hints.length
				? h('ul', { class: 'wqbk-hints' }, res.hints.map(function (t) { return h('li', { text: t }); }))
				: null,
			h('div', { class: 'wqbk-actions' }, backButton(1))
		);
	}

	/* -------------------------------------------------------- step 3: details */

	function inputRow(id, label, type, value, onInput, opts) {
		opts = opts || {};
		return h('div', { class: 'wqbk-field' + (opts.half ? ' wqbk-half' : '') },
			h('label', { for: id, text: label + (opts.required ? '' : ' (optional)') }),
			h('input', {
				id: id, type: type, value: value || '', required: !!opts.required,
				autocomplete: opts.autocomplete || 'off', placeholder: opts.placeholder || null,
				oninput: function (e) { onInput(e.target.value); }
			})
		);
	}

	function customField(f) {
		var id = 'wqbk-f-' + f.key;
		var val = state.details.fields[f.key] || '';
		var label = f.label + (f.required ? '' : ' (optional)');
		var control;

		if (f.type === 'textarea') {
			control = h('textarea', {
				id: id, rows: '3', placeholder: f.placeholder || null, text: val,
				oninput: function (e) { state.details.fields[f.key] = e.target.value; }
			});
		} else if (f.type === 'select') {
			control = h('select', {
				id: id,
				onchange: function (e) { state.details.fields[f.key] = e.target.value; }
			}, h('option', { value: '', text: 'Select...' }),
				(f.options || []).map(function (o) { return h('option', { value: o, selected: o === val, text: o }); })
			);
		} else if (f.type === 'checkbox') {
			return h('div', { class: 'wqbk-field wqbk-check' },
				h('label', { for: id },
					h('input', {
						id: id, type: 'checkbox', checked: val === '1',
						onchange: function (e) { state.details.fields[f.key] = e.target.checked ? '1' : ''; }
					}),
					h('span', { text: f.label + (f.required ? '' : ' (optional)') })
				)
			);
		} else {
			control = h('input', {
				id: id, type: f.type, value: val, placeholder: f.placeholder || null,
				step: f.type === 'number' ? 'any' : null,
				oninput: function (e) { state.details.fields[f.key] = e.target.value; }
			});
		}

		return h('div', { class: 'wqbk-field' }, h('label', { for: id, text: label }), control);
	}

	function validateDetails() {
		var d = state.details;
		if (!d.first_name.trim() || !d.last_name.trim()) { return 'Please enter your first and last name.'; }
		if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(d.email.trim())) { return 'Please enter a valid email address.'; }
		var fields = state.config.fields || [];
		for (var i = 0; i < fields.length; i++) {
			var f = fields[i];
			if (f.required && !String(d.fields[f.key] || '').trim()) {
				return f.label + (f.type === 'checkbox' ? ' must be ticked.' : ' is required.');
			}
		}
		return '';
	}

	function accountOption(d) {
		var mode = state.config.account_mode || 'off';
		if (mode === 'ask') {
			return h('div', { class: 'wqbk-field wqbk-check' },
				h('label', {},
					h('input', {
						type: 'checkbox', checked: d.create_account ? 'checked' : null,
						onchange: function (e) { d.create_account = e.target.checked; }
					}),
					' Create an account so I can manage my bookings (we will email you a link to set a password)'
				)
			);
		}
		if (mode === 'auto') {
			return h('p', { class: 'wqbk-note', text: 'We will create an account for you so you can manage your bookings. Check your email for a link to set your password.' });
		}
		return null;
	}

	function stepDetails() {
		var d = state.details;
		var fields = state.config.fields || [];

		return h('section', { class: 'wqbk-panel' },
			h('h2', { class: 'wqbk-title', text: state.config.steps.details }),
			summaryBar(),
			h('div', { class: 'wqbk-form' },
				h('div', { class: 'wqbk-row' },
					inputRow('wqbk-first', 'First name', 'text', d.first_name, function (v) { d.first_name = v; }, { required: true, half: true, autocomplete: 'given-name' }),
					inputRow('wqbk-last', 'Last name', 'text', d.last_name, function (v) { d.last_name = v; }, { required: true, half: true, autocomplete: 'family-name' })
				),
				inputRow('wqbk-email', 'Email', 'email', d.email, function (v) { d.email = v; }, { required: true, autocomplete: 'email' }),
				inputRow('wqbk-phone', 'Phone', 'tel', d.phone, function (v) { d.phone = v; }, { autocomplete: 'tel' }),
				fields.map(customField),
				h('div', { class: 'wqbk-field' },
					h('label', { for: 'wqbk-notes', text: 'Special requests (optional)' }),
					h('textarea', {
						id: 'wqbk-notes', rows: '3', text: d.notes,
						oninput: function (e) { d.notes = e.target.value; }
					})
				),
				accountOption(d),
				h('div', { class: 'wqbk-hp', 'aria-hidden': 'true' },
					h('label', { for: 'wqbk-website', text: 'Leave this field empty' }),
					h('input', {
						id: 'wqbk-website', type: 'text', tabindex: '-1', autocomplete: 'off', value: d.website,
						oninput: function (e) { d.website = e.target.value; }
					})
				)
			),
			errorBox(),
			h('div', { class: 'wqbk-actions' },
				backButton(2),
				h('button', {
					type: 'button', class: 'wqbk-btn',
					onclick: function () {
						var problem = validateDetails();
						if (problem) {
							state.error = problem;
							render();
							return;
						}
						go(4);
					}
				}, 'Continue to ' + state.config.steps.checkout.toLowerCase())
			)
		);
	}

	/* ------------------------------------------------------- step 4: checkout */

	function summaryRow(label, value) {
		return h('div', { class: 'wqbk-sum-row' }, h('dt', { text: label }), h('dd', { text: value }));
	}

	function stepCheckout() {
		var cfg = state.config;
		var svc = state.service;
		var gateways = cfg.gateways || [];
		if (!state.gateway && gateways.length === 1) {
			state.gateway = gateways[0].id;
		}

		var summary = h('dl', { class: 'wqbk-summary' },
			summaryRow(cfg.labels.service_singular, svc.name),
			isSingle()
				? summaryRow(cfg.labels.date, longDate(state.checkIn))
				: [
					summaryRow(cfg.labels.start, longDate(state.checkIn)),
					summaryRow(cfg.labels.end, longDate(state.checkOut)),
					summaryRow(cfg.labels.duration, nights() + ' ' + unit(nights()))
				],
			summaryRow(cap(cfg.labels.guest_plural), String(state.guests)),
			applyFilters('checkout.rows', [], hookContext()),
			h('div', { class: 'wqbk-sum-row wqbk-sum-total' }, h('dt', { text: 'Total' }), h('dd', { text: applyFilters('checkout.total', { amount: svc.total, text: svc.total_formatted }, hookContext()).text }))
		);
		var options = applyFilters('checkout.options', [], hookContext());

		var methods = gateways.length
			? h('fieldset', { class: 'wqbk-methods' },
				h('legend', { text: 'Payment method' }),
				gateways.map(function (g) {
					return h('label', { class: 'wqbk-method' + (state.gateway === g.id ? ' is-selected' : '') },
						h('input', {
							type: 'radio', name: 'wqbk-gateway', value: g.id, checked: state.gateway === g.id,
							onchange: function () { state.gateway = g.id; render(); }
						}),
						h('span', { class: 'wqbk-method-text' },
							h('strong', { text: g.title }),
							g.description ? h('small', { text: g.description }) : null
						)
					);
				})
			)
			: h('div', { class: 'wqbk-error', role: 'alert', text: 'No payment methods are available right now. Please contact us to complete your booking.' });

		var terms = null;
		if (cfg.terms_url) {
			terms = h('div', { class: 'wqbk-field wqbk-check' },
				h('label', { for: 'wqbk-terms' },
					h('input', {
						id: 'wqbk-terms', type: 'checkbox', checked: state.accept,
						onchange: function (e) { state.accept = e.target.checked; }
					}),
					h('span', null,
						'I agree to the ',
						h('a', { href: cfg.terms_url, target: '_blank', rel: 'noopener' }, 'terms and conditions')
					)
				)
			);
		}

		if (state.redirecting) {
			return h('section', { class: 'wqbk-panel' },
				h('h2', { class: 'wqbk-title', text: cfg.steps.checkout }),
				h('p', { class: 'wqbk-hint', role: 'status', text: 'Taking you to the payment page...' })
			);
		}

		return h('section', { class: 'wqbk-panel' },
			h('h2', { class: 'wqbk-title', text: cfg.steps.checkout }),
			summary,
			options,
			methods,
			terms,
			errorBox(),
			h('div', { class: 'wqbk-actions' },
				backButton(3),
				h('button', {
					type: 'button', class: 'wqbk-btn',
					disabled: state.busy || !gateways.length,
					onclick: submit
				}, state.busy ? 'Please wait...' : 'Complete booking')
			)
		);
	}

	function returnUrl() {
		var u = new URL(window.location.href);
		u.searchParams.delete('wqbk_status');
		u.searchParams.delete('wqbk_ref');
		u.hash = '';
		return u.toString();
	}

	function submit() {
		if (!state.gateway) {
			state.error = 'Please choose a payment method.';
			render();
			return;
		}
		if (state.config.terms_url && !state.accept) {
			state.error = 'Please accept the terms and conditions.';
			render();
			return;
		}

		var d = state.details;
		state.busy = true;
		state.error = '';
		render();

		request('book', {
			body: applyFilters('book.payload', {
				check_in: state.checkIn,
				check_out: state.checkOut,
				guests: state.guests,
				service_id: state.service.id,
				first_name: d.first_name,
				last_name: d.last_name,
				email: d.email,
				phone: d.phone,
				notes: d.notes,
				fields: d.fields,
				create_account: !!d.create_account,
				gateway: state.gateway,
				accept_terms: state.accept,
				website: d.website,
				return_url: returnUrl()
			}, hookContext())
		}).then(handleResult).catch(function (err) {
			state.busy = false;
			state.error = err.message;
			render();
		});
	}

	function postForm(action, fields) {
		var form = h('form', { method: 'post', action: action, style: 'display:none' });
		Object.keys(fields || {}).forEach(function (k) {
			form.appendChild(h('input', { type: 'hidden', name: k, value: String(fields[k]) }));
		});
		document.body.appendChild(form);
		form.submit();
	}

	function handleResult(res) {
		var r = res.result || {};
		if (r.type === 'form' && /^https:\/\//i.test(r.action || '')) {
			state.redirecting = true;
			render();
			postForm(r.action, r.fields);
		} else if (r.type === 'redirect' && /^https:\/\//i.test(r.url || '')) {
			state.redirecting = true;
			render();
			window.location.href = r.url;
		} else {
			state.done = { reference: res.reference, message: r.message || 'Thank you! Your booking is in.', bank: r.bank_details || '' };
			state.busy = false;
			go(5);
		}
	}

	/* ------------------------------------------------------------- step 5: done */

	function stepDone() {
		var done = state.done;
		return h('section', { class: 'wqbk-panel wqbk-done' },
			h('h2', { class: 'wqbk-title', text: 'Booking received' }),
			h('p', { class: 'wqbk-done-msg', role: 'status', text: done.message }),
			h('p', { class: 'wqbk-ref' }, 'Booking reference ', h('strong', { text: done.reference })),
			done.bank ? h('pre', { class: 'wqbk-bank', text: done.bank }) : null,
			h('p', { class: 'wqbk-hint', text: 'A confirmation has been emailed to ' + state.details.email + '.' }),
			h('div', { class: 'wqbk-actions' },
				h('button', { type: 'button', class: 'wqbk-btn wqbk-btn-ghost', onclick: reset }, 'Make another booking')
			)
		);
	}

	function reset() {
		state.checkIn = '';
		state.checkOut = '';
		state.results = null;
		state.service = null;
		state.gateway = '';
		state.accept = false;
		state.done = null;
		state.redirecting = false;
		state.details = { first_name: '', last_name: '', email: '', phone: '', notes: '', website: '', fields: {}, create_account: false };
		go(1);
	}

	/* ------------------------------------------------------------------ render */

	function render() {
		var active = document.activeElement;
		var focusId = active && root.contains(active) ? active.id : '';

		while (root.firstChild) {
			root.removeChild(root.firstChild);
		}

		if (state.step === 0) {
			root.appendChild(h('p', { class: 'wqbk-hint', text: 'Loading...' }));
			return;
		}

		if (state.step <= 4) {
			root.appendChild(stepper());
		}
		var view = [null, stepDates, stepServices, stepDetails, stepCheckout, stepDone][state.step];
		root.appendChild(view());

		if (focusId) {
			var again = document.getElementById(focusId);
			if (again && typeof again.focus === 'function') {
				again.focus();
			}
		}
	}

	// Coming back from the payment page with the browser's back button.
	window.addEventListener('pageshow', function (e) {
		if (e.persisted && state.redirecting) {
			state.redirecting = false;
			state.busy = false;
			render();
		}
	});

	/* -------------------------------------------------------------------- start */

	render();
	request('config').then(function (config) {
		state.config = config;
		var t = parse(config.min_date || config.today);
		state.view = { y: t.y, m: t.m };
		state.step = 1;
		render();
		ensureMonths();
		if (boot.nonce) {
			// Signed-in customer: pre-fill the details step. Fails quietly for everyone else.
			request('me', { nonce: boot.nonce }).then(function (me) {
				['first_name', 'last_name', 'email', 'phone'].forEach(function (k) {
					if (!state.details[k] && me && me[k]) {
						state.details[k] = String(me[k]);
					}
				});
			}).catch(function () {});
		}
	}).catch(function (err) {
		while (root.firstChild) {
			root.removeChild(root.firstChild);
		}
		root.appendChild(h('div', { class: 'wqbk-error', role: 'alert', text: err.message }));
	});
})();
