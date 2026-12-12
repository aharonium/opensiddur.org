/* Open Siddur Upload Form: steps, conditional sections, help tips, review, and category/tag suggestions.
   Progressive enhancement: without this script the form is one long page and still submits. */
(function () {
	'use strict';

	var cfg = window.osUploadForm || {};

	function ready(fn) {
		if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); }
	}
	function $$(root, sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }

	/* ---------- values and conditions ---------- */

	function fieldValues(form, name) {
		var vals = [];
		$$(form, '[name="' + name + '"], [name="' + name + '[]"]').forEach(function (el) {
			if (el.type === 'radio' || el.type === 'checkbox') {
				if (el.checked) { vals.push(el.value); }
			} else if (el.value) {
				vals.push(el.value);
			}
		});
		return vals;
	}

	// data-when="field|field2" data-is="prefix|prefix2": shown when any field has a value starting with any prefix.
	function conditionMet(form, el) {
		var names = el.getAttribute('data-when').split('|');
		var prefixes = el.getAttribute('data-is').split('|');
		return names.some(function (n) {
			return fieldValues(form, n).some(function (v) {
				return prefixes.some(function (p) { return v.indexOf(p) === 0; });
			});
		});
	}

	function isHidden(el, form) {
		var h = el.closest('[hidden]:not(fieldset.os-step)');
		return !!(h && form.contains(h));
	}

	/* ---------- help tips: close on outside click or Escape ---------- */

	document.addEventListener('click', function (e) {
		$$(document, 'details.os-help[open]').forEach(function (d) {
			if (!d.contains(e.target)) { d.open = false; }
		});
	});
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			$$(document, 'details.os-help[open]').forEach(function (d) {
				d.open = false;
				var s = d.querySelector('summary');
				if (s && d.contains(document.activeElement)) { s.focus(); }
			});
		}
	});

	/* ---------- the stepper ---------- */

	function initForm(form) {
		if (form.getAttribute('data-os-init')) { return; }
		form.setAttribute('data-os-init', '1');

		var steps = $$(form, 'fieldset.os-step');
		var nav = form.querySelector('.os-step-nav');
		var progress = form.querySelector('.os-progress');
		if (!steps.length || !nav) { return; }

		var back = nav.querySelector('.os-back');
		var next = nav.querySelector('.os-next');
		var current = 0;
		var furthest = 0;

		form.classList.add('os-steps-on');
		nav.hidden = false;
		steps.forEach(function (s) {
			var lg = s.querySelector('legend');
			if (lg) { lg.setAttribute('tabindex', '-1'); }
		});

		// Logged-in visitors have contributed before.
		if (form.classList.contains('os-logged-in') && !fieldValues(form, 'os-status').length) {
			var r = form.querySelector('input[name="os-status"][value^="I\'ve"]');
			if (r) { r.checked = true; }
		}

		function stepActive(s) { return !s.hasAttribute('data-when') || conditionMet(form, s); }
		function activeSteps() { return steps.filter(stepActive); }

		function applyConditions() {
			$$(form, '.os-when').forEach(function (el) { el.hidden = !conditionMet(form, el); });

			// The SIL Open Font License is offered only when the work is a font.
			var ofl = form.querySelector('input[name="os-license"][value^="SIL Open Font"]');
			if (ofl) {
				var isFont = fieldValues(form, 'os-kind').some(function (v) { return v.indexOf('A font') === 0; });
				var item = ofl.closest('.wpcf7-list-item') || ofl.parentNode;
				item.hidden = !isFont;
				if (!isFont && ofl.checked) {
					var bysa = form.querySelector('input[name="os-license"][value*="ShareAlike"]');
					if (bysa) { bysa.checked = true; }
				}
			}
		}

		function render(focusLegend) {
			applyConditions();
			var act = activeSteps();
			if (act.indexOf(steps[current]) < 0) {
				// The current step was switched off; fall back to the nearest earlier active one.
				for (var i = current; i >= 0; i--) { if (stepActive(steps[i])) { current = i; break; } }
			}
			var pos = act.indexOf(steps[current]);
			steps.forEach(function (s, i) { s.hidden = i !== current; });
			back.hidden = pos <= 0;
			next.hidden = pos === act.length - 1;

			if (progress) {
				progress.innerHTML = '';
				var ol = document.createElement('ol');
				act.forEach(function (s, k) {
					var li = document.createElement('li');
					var idx = steps.indexOf(s);
					var b = document.createElement('button');
					b.type = 'button';
					b.className = 'os-btn';
					b.textContent = (k + 1) + '. ' + (s.getAttribute('data-title') || '');
					if (idx === current) { b.setAttribute('aria-current', 'step'); b.classList.add('is-selected'); li.className = 'is-current'; }
					else if (idx < current || idx <= furthest) { li.className = 'is-done'; }
					if (idx > furthest || idx === current) { b.disabled = idx !== current; }
					b.addEventListener('click', function () {
						if (idx > current && !validateStep(steps[current])) { return; }
						go(idx);
					});
					li.appendChild(b);
					ol.appendChild(li);
				});
				progress.appendChild(ol);
			}

			if (steps[current].querySelector('.os-review')) { buildReview(); }

			if (focusLegend) {
				var lg = steps[current].querySelector('legend');
				var top = (progress || form).getBoundingClientRect().top + window.pageYOffset - 20;
				if (top < window.pageYOffset) { window.scrollTo({ top: top, behavior: 'smooth' }); }
				if (lg) { lg.focus({ preventScroll: true }); }
			}
		}

		function go(idx) {
			current = idx;
			if (idx > furthest) { furthest = idx; }
			render(true);
		}

		function step(dir) {
			var act = activeSteps();
			var pos = act.indexOf(steps[current]) + dir;
			if (pos >= 0 && pos < act.length) { go(steps.indexOf(act[pos])); }
		}

		/* ----- per-step checks (the server checks everything again) ----- */

		function clearTips(scope) {
			$$(scope, '.os-js-tip').forEach(function (t) { t.remove(); });
			$$(scope, '.os-js-invalid').forEach(function (f) { f.classList.remove('os-js-invalid'); });
		}

		function addTip(field, msg) {
			field.classList.add('os-js-invalid');
			var t = document.createElement('span');
			t.className = 'wpcf7-not-valid-tip os-js-tip';
			t.setAttribute('role', 'alert');
			t.textContent = msg;
			field.appendChild(t);
		}

		function validateStep(s) {
			clearTips(s);
			var first = null;
			$$(s, '.os-field').forEach(function (f) {
				if (isHidden(f, form)) { return; }
				var msg = '';
				var required = !!f.querySelector('.os-label .os-req');
				var inputs = $$(f, 'input, select, textarea').filter(function (el) {
					return el.name && el.type !== 'hidden' && el.type !== 'file' && el.type !== 'submit';
				});
				if (f.getAttribute('data-review') === 'files') {
					if (required && !uploadedIds(f).length) {
						msg = f.querySelector('li[id^="selected_file_"]') ? 'Please wait for your files to finish uploading.' : 'Please add at least one file.';
					}
				} else if (f.classList.contains('os-checks')) {
					if (inputs.some(function (el) { return el.type === 'checkbox' && !el.checked; })) {
						msg = 'Please tick both boxes to continue.';
					}
				} else if (required && inputs.length && !inputs.some(function (el) {
					return (el.type === 'radio' || el.type === 'checkbox') ? el.checked : el.value.trim() !== '';
				})) {
					msg = (inputs[0].type === 'radio' || inputs[0].tagName === 'SELECT') ? 'Please choose one.' : 'Please fill in this field.';
				}
				if (!msg) {
					inputs.forEach(function (el) {
						if (!msg && el.value && el.validity && (el.validity.typeMismatch || el.validity.badInput)) {
							msg = el.type === 'email' ? 'Please check this email address.'
								: el.type === 'url' ? 'Please enter a full web address, starting with https://'
								: 'Please check this value.';
						}
					});
				}
				if (msg) {
					addTip(f, msg);
					if (!first) { first = f; }
				}
			});
			if (first) {
				var el = first.querySelector('input:not([type=hidden]), select, textarea');
				first.scrollIntoView({ behavior: 'smooth', block: 'center' });
				if (el) { el.focus({ preventScroll: true }); }
				return false;
			}
			return true;
		}

		back.addEventListener('click', function () { step(-1); });
		next.addEventListener('click', function () {
			if (validateStep(steps[current])) { step(1); }
		});

		form.addEventListener('change', function (e) {
			var f = e.target.closest && e.target.closest('.os-field');
			if (f) { clearTips(f); }
			render(false);
		});
		form.addEventListener('input', function (e) {
			var f = e.target.closest && e.target.closest('.os-js-invalid');
			if (f) { clearTips(f); }
		});

		// Enter in a one-line field moves to the next step instead of submitting early.
		form.addEventListener('keydown', function (e) {
			if (e.key !== 'Enter' || e.defaultPrevented) { return; }
			var t = e.target;
			if (!t.matches || !t.matches('input') || t.matches('[type=submit], [type=button], [type=checkbox], [type=radio]')) { return; }
			var act = activeSteps();
			if (act.indexOf(steps[current]) < act.length - 1) {
				e.preventDefault();
				next.click();
			}
		});

		/* ----- review ----- */

		// CF7 Drop Uploader adds one hidden input (named like the field, with []) per finished file.
		// Matched by the id the uploader gives it (hidden_file_N), not by name, so it works whatever
		// name the uploader ends up giving the input.
		function uploadedIds(f) {
			return $$(f, 'input[type=hidden][id^="hidden_file_"]').filter(function (i) {
				return i.name !== 'cf7du_submission_id' && i.value;
			});
		}

		function reviewValue(f) {
			if (f.getAttribute('data-review') === 'files') {
				var names = [];
				uploadedIds(f).forEach(function (i) {
					var zone = i.closest('.drop_uploader') || f;
					var li = zone.querySelector('#selected_file_' + String(i.id).replace('hidden_file_', ''));
					var label = li && (li.querySelector('.title') || li.querySelector('span'));
					var t = label ? label.textContent.trim() : '';
					if (t && names.indexOf(t) < 0) { names.push(t); }
				});
				return names.length ? names.join(', ') : '';
			}
			if (f.classList.contains('os-checks')) {
				var boxes = $$(f, 'input[type=checkbox]');
				return boxes.length && boxes.every(function (b) { return b.checked; }) ? 'All confirmed' : 'Not yet confirmed';
			}
			var vals = [];
			$$(f, 'input, select, textarea').forEach(function (el) {
				if (!el.name || el.type === 'hidden' || el.type === 'file') { return; }
				if (el.type === 'radio' || el.type === 'checkbox') {
					if (el.checked) { vals.push(el.value); }
				} else if (el.tagName === 'SELECT') {
					if (el.value) { vals.push(el.options[el.selectedIndex].text); }
				} else if (el.value.trim()) {
					vals.push(el.value.trim().replace(/;\s*$/, ''));
				}
			});
			return vals.join('; ');
		}

		function buildReview() {
			var box = form.querySelector('.os-review');
			if (!box) { return; }
			box.innerHTML = '';
			activeSteps().forEach(function (s) {
				if (s.contains(box)) { return; }
				var sec = document.createElement('section');
				var h = document.createElement('h4');
				h.textContent = s.getAttribute('data-title') || '';
				var edit = document.createElement('button');
				edit.type = 'button';
				edit.className = 'os-btn os-edit';
				edit.textContent = 'Edit';
				edit.setAttribute('aria-label', 'Edit ' + h.textContent);
				edit.addEventListener('click', function () { go(steps.indexOf(s)); });
				h.appendChild(edit);
				sec.appendChild(h);
				var dl = document.createElement('dl');
				$$(s, '.os-field').forEach(function (f) {
					if (isHidden(f, form)) { return; }
					var v = reviewValue(f);
					if (!v && f.getAttribute('data-review') === 'files' && f.querySelector('.os-req')) { v = '(none)'; }
					if (!v) { return; }
					var dt = document.createElement('dt');
					dt.textContent = f.getAttribute('data-label') || '';
					var dd = document.createElement('dd');
					dd.textContent = v.length > 400 ? v.slice(0, 400) + '…' : v;
					dl.appendChild(dt);
					dl.appendChild(dd);
				});
				sec.appendChild(dl);
				box.appendChild(sec);
			});
		}

		/* ----- Contact Form 7 events ----- */

		var wrapper = form.closest('.wpcf7') || form;

		wrapper.addEventListener('wpcf7invalid', function () {
			setTimeout(function () {
				var bad = form.querySelector('.wpcf7-not-valid');
				var s = bad && bad.closest('fieldset.os-step');
				if (s) {
					go(steps.indexOf(s));
					var f = bad.closest('.os-field') || bad;
					f.scrollIntoView({ behavior: 'smooth', block: 'center' });
				}
			}, 60);
		});

		wrapper.addEventListener('wpcf7mailsent', function () {
			form.classList.add('os-done');
			var done = form.querySelector('.os-done-panel');
			if (!done) {
				done = document.createElement('div');
				done.className = 'os-done-panel';
				done.setAttribute('tabindex', '-1');
				done.innerHTML =
					'<h3>Thank you for sharing your work!</h3>' +
					'<p>Your contribution is on its way to our volunteer editors, and a receipt is on its way to your inbox. ' +
					'We may write with questions, and we’ll let you know when it’s published.</p>' +
					'<p>To add or correct anything, reply to your receipt or use our <a href="https://opensiddur.org/contact/">contact form</a>. ' +
					'If you’d like to help keep the project going, here’s <a href="https://opensiddur.org/help/donations/">how you can support it</a>.</p>' +
					'<p><button type="button" class="os-btn os-again">Share another work</button></p>';
				form.insertBefore(done, form.firstChild);
				done.querySelector('.os-again').addEventListener('click', function () {
					form.classList.remove('os-done');
					furthest = 0;
					go(0);
				});
			}
			done.focus();
			done.scrollIntoView({ behavior: 'smooth', block: 'start' });
		});

		// CF7 Drop Uploader announces finished (or refused) files with a jQuery event: clear any
		// "please wait" or "add a file" message on that field.
		if (window.jQuery) {
			window.jQuery(form).on('file_upload_end', function (e) {
				var f = e.target && e.target.closest ? e.target.closest('.os-field') : null;
				if (f) { clearTips(f); }
			});
		}

		form.addEventListener('reset', function () { setTimeout(function () { render(false); }, 0); });

		render(false);
		$$(form, 'input.os-suggest').forEach(function (input) {
			attachSuggest(input, input.classList.contains('os-suggest-categories') ? 'categories' : 'tags');
		});
	}

	/* ---------- category and tag suggestions ---------- */

	var termsPromise = null;
	function fold(s) { return String(s).normalize('NFD').replace(/\p{M}/gu, '').toLowerCase(); }

	function loadTerms() {
		if (!termsPromise) {
			var empty = { categories: [], tags: [] };
			termsPromise = cfg.termsUrl
				? fetch(cfg.termsUrl, { credentials: 'omit' })
					.then(function (r) { return r.ok ? r.json() : empty; })
					.catch(function () { return empty; })
				: Promise.resolve(empty);
			termsPromise = termsPromise.then(function (d) {
				(d.categories || []).forEach(function (c) { c.v = c.p || c.n; c.fn = fold(c.n); c.fk = fold(c.p || c.n); });
				(d.tags || []).forEach(function (t) { t.v = t.n; t.fn = fold(t.n); t.fk = t.fn; });
				return d;
			});
		}
		return termsPromise;
	}

	var suggestCount = 0;

	function attachSuggest(input, kind) {
		var listId = (input.id || 'os-suggest') + '-list-' + (++suggestCount);
		var holder = input.parentNode;
		holder.classList.add('os-suggest-holder');
		var list = document.createElement('ul');
		list.className = 'os-suggest-list';
		list.id = listId;
		list.setAttribute('role', 'listbox');
		list.hidden = true;
		holder.appendChild(list);

		input.setAttribute('role', 'combobox');
		input.setAttribute('aria-autocomplete', 'list');
		input.setAttribute('aria-expanded', 'false');
		input.setAttribute('aria-controls', listId);
		input.setAttribute('autocomplete', 'off');
		if (!input.placeholder) {
			input.placeholder = kind === 'categories' ? 'Start typing, e.g. Shabbat, Hanukkah, bedtime…' : 'Start typing, e.g. healing, Jerusalem, Hasidism…';
		}

		var items = [];
		var active = -1;

		function parts() {
			var v = input.value;
			var cut = v.lastIndexOf(';');
			return { before: v.slice(0, cut + 1), token: v.slice(cut + 1).trim() };
		}

		function close() {
			list.hidden = true;
			list.innerHTML = '';
			items = [];
			active = -1;
			input.setAttribute('aria-expanded', 'false');
			input.removeAttribute('aria-activedescendant');
		}

		function highlight(i) {
			active = i;
			$$(list, 'li').forEach(function (li, k) {
				li.setAttribute('aria-selected', k === i ? 'true' : 'false');
				if (k === i) {
					input.setAttribute('aria-activedescendant', li.id);
					li.scrollIntoView({ block: 'nearest' });
				}
			});
		}

		function choose(item) {
			var p = parts();
			var before = p.before ? p.before.replace(/\s*$/, ' ') : '';
			input.value = before + item.v + '; ';
			close();
			input.focus();
			input.dispatchEvent(new Event('change', { bubbles: true }));
		}

		function update() {
			loadTerms().then(function (data) {
				var token = parts().token;
				if (token.length < 2) { close(); return; }
				var q = fold(token);
				var chosen = input.value.split(';').map(function (s) { return fold(s.trim()); });
				var res = [];
				(data[kind] || []).forEach(function (it) {
					var at = it.fk.indexOf(q);
					if (at < 0 || chosen.indexOf(fold(it.v)) >= 0) { return; }
					var score = it.fn.indexOf(q) === 0 ? 0 : (it.fn.indexOf(q) > 0 ? 1 : 2);
					if (score > 0 && new RegExp('(^|[\\s›(\\-])' + q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).test(it.fk)) { score -= 0.5; }
					res.push({ it: it, s: score });
				});
				res.sort(function (a, b) { return a.s - b.s || b.it.c - a.it.c || a.it.v.localeCompare(b.it.v); });
				items = res.slice(0, 12).map(function (r) { return r.it; });

				list.innerHTML = '';
				if (!items.length) {
					var none = document.createElement('li');
					none.className = 'os-suggest-none';
					none.setAttribute('role', 'option');
					none.setAttribute('aria-disabled', 'true');
					none.id = listId + '-none';
					none.textContent = kind === 'categories'
						? 'No matching category: your suggestion is welcome as typed.'
						: 'A new tag: it will be added as typed.';
					list.appendChild(none);
				}
				items.forEach(function (it, k) {
					var li = document.createElement('li');
					li.id = listId + '-' + k;
					li.setAttribute('role', 'option');
					li.setAttribute('aria-selected', 'false');
					var main = document.createElement('span');
					main.className = 'os-s-main';
					main.textContent = kind === 'categories' ? it.n : it.v;
					li.appendChild(main);
					if (kind === 'categories' && it.p && it.p !== it.n) {
						var path = document.createElement('span');
						path.className = 'os-s-path';
						path.textContent = it.p.slice(0, it.p.length - it.n.length).replace(/\s*›\s*$/, '');
						li.appendChild(path);
					}
					var c = document.createElement('span');
					c.className = 'os-s-count';
					c.textContent = it.c === 1 ? '1 post' : it.c + ' posts';
					li.appendChild(c);
					li.addEventListener('mousedown', function (e) { e.preventDefault(); choose(it); });
					list.appendChild(li);
				});
				list.hidden = false;
				input.setAttribute('aria-expanded', 'true');
				active = -1;
			});
		}

		input.addEventListener('focus', loadTerms);
		input.addEventListener('input', update);
		input.addEventListener('blur', function () { setTimeout(close, 150); });
		input.addEventListener('keydown', function (e) {
			// Enter never submits or changes step from here: it picks a suggestion or ends the current entry.
			if (e.key === 'Enter') {
				e.preventDefault();
				if (!list.hidden && active >= 0 && items[active]) { choose(items[active]); return; }
				var p = parts();
				if (p.token) { input.value = input.value.replace(/\s*$/, '') + '; '; }
				close();
				return;
			}
			if (list.hidden) {
				if (e.key === 'ArrowDown') { update(); e.preventDefault(); }
				return;
			}
			if (e.key === 'ArrowDown') { e.preventDefault(); if (items.length) { highlight((active + 1) % items.length); } }
			else if (e.key === 'ArrowUp') { e.preventDefault(); if (items.length) { highlight((active - 1 + items.length) % items.length); } }
			else if (e.key === 'Escape') { e.preventDefault(); close(); }
			else if (e.key === 'Tab') { close(); }
		});
	}

	ready(function () {
		$$(document, 'form.wpcf7-form').forEach(function (form) {
			if (form.querySelector('input[name="os-upload-form"]')) { initForm(form); }
		});
	});
})();
