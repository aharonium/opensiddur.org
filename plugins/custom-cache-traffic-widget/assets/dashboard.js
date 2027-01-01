(() => {
	const root = document.getElementById('os-cache');
	if (!root || !window.OpenSiddurCache) return;
	const body = document.getElementById('os-cache-body');
	const CF_LIMIT = 100; // addresses Cloudflare takes at once

	const el = (tag, className, ...content) => {
		const node = document.createElement(tag);
		if (className) node.className = className;
		node.append(...content.flat().filter((c) => c !== null && c !== undefined && c !== ''));
		return node;
	};
	const button = (text, onClick) => {
		const b = el('button', 'button button-small', text);
		b.type = 'button';
		b.addEventListener('click', () => onClick(b));
		return b;
	};

	// The same moment on the site's clock (the time zone set in WordPress) and the server's
	const utc = (s) => new Date(s * 1000).toISOString().slice(0, 19).replace('T', ' ') + ' UTC';
	const site = (s) => {
		try {
			return new Date(s * 1000).toLocaleString('en-US', { timeZone: OpenSiddurCache.zone, month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short' });
		} catch (e) {
			return '';
		}
	};
	const mine = (s) => new Date(s * 1000).toLocaleString([], { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short' });
	const when = (s) => {
		const d = new Date(s * 1000);
		const t = el('time', '', d.toLocaleString([], { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }));
		t.dateTime = d.toISOString();
		t.title = [site(s) && `WordPress: ${site(s)}`, `Server: ${utc(s)}`].filter(Boolean).join('\n');
		return t;
	};
	const count = (n, one, many = `${one}s`) => `${n.toLocaleString()} ${n === 1 ? one : many}`;

	const ask = async (action, extra = {}) => {
		const data = new FormData();
		Object.entries({ action, nonce: OpenSiddurCache.nonce, ...extra }).forEach(([k, v]) => data.append(k, v));
		const response = await fetch(OpenSiddurCache.ajaxurl, { method: 'POST', credentials: 'same-origin', body: data });
		if (response.status === 403) throw new Error('Your session has expired. Reload the Dashboard.');
		const result = await response.json().catch(() => ({}));
		if (!result.success) throw new Error(result.data?.message ?? 'The server gave no answer.');
		return result.data;
	};

	const copyButton = (label, text, source) => button(label, async (b) => {
		try {
			await navigator.clipboard.writeText(text);
			b.textContent = 'Copied';
		} catch (e) {
			if (source.closest('details')) source.closest('details').open = true;
			getSelection().selectAllChildren(source);
			b.textContent = 'Selected: press Ctrl+C';
		}
		setTimeout(() => { b.textContent = label; }, 3000);
	});

	const NAMES = { all: 'All W3TC caches', minify: 'Minified files', pages: 'All cached pages', browsercache: 'Browser cache', cdn: 'CDN' };
	const what = (e) => {
		const kinds = e.emptied.includes('all') ? ['all'] : e.emptied;
		const parts = kinds.map((k) => NAMES[k] ?? k);
		if (!parts.length) parts.push(e.posts ? 'A post was saved' : 'Cloudflare only');
		return parts.join(', ');
	};
	const cloudflare = (e) => (e.cf === null ? 'not emptied' : e.cf === 'ok' ? 'emptied' : `failed: ${e.cf}`);

	const purges = (c) => {
		const box = el('section', '', el('h3', '', 'Last emptied'));
		if (c.busy_until) {
			box.append(el('p', 'os-note', 'Expect extra load until about ', when(c.busy_until), ' while pages and files are saved again.'));
		}
		if (c.settings.cf_on_edit) {
			box.append(el('p', 'os-note', 'W3TC is set to empty all of Cloudflare each time a post is saved. Unless Cloudflare caches your pages, turn off “Flush Cloudflare on Post Modifications” in W3TC’s General Settings.'));
		}
		const r = c.rate;
		if (r.often) {
			box.append(el('p', 'os-note', el('strong', '', `Every page was emptied ${r.day} times in the last 24 hours.`), ' Each time, the server has to build the pages again. Most often: ', `${r.cause} (${count(r.times, 'time')}).`));
		}
		box.append(c.full
			? el('p', '', el('strong', '', what(c.full)), ': ', when(c.full.time), `, by ${c.full.by}.`, c.full.why ? ` Cause: ${c.full.why}.` : '')
			: el('p', '', 'Nothing has been emptied in full since this record began, ', when(c.since), '.'));
		if (c.full) {
			box.append(el('p', 'os-small', `Every page emptied: ${count(r.day, 'time')} in the last 24 hours, ${r.partial ? 'at least ' : ''}${r.week} in the last 7 days.`));
		}
		box.append(c.cf
			? el('p', '', el('strong', '', 'Cloudflare, by W3TC'), ': ', when(c.cf.time), ', ', c.cf.cf === 'ok' ? 'worked.' : el('strong', '', `failed: ${c.cf.cf}`))
			: el('p', '', 'W3TC hasn’t emptied Cloudflare since then.'));

		if (c.spared.count) {
			box.append(el('p', 'os-small', `Unneeded purges prevented: ${c.spared.count.toLocaleString()}, the last one `, when(c.spared.time), '. Co-Authors Plus or Yoast SEO had only updated its own notes, which readers never see.'));
		}
		const days = Object.entries(c.edits);
		if (c.entries.length || days.length) {
			const rows = c.entries.map((e) => el('tr', '', el('td', '', when(e.time)), el('td', '', what(e), e.why ? `. Cause: ${e.why}` : '', e.posts && e.emptied.length ? '. A post was saved in the same request' : ''), el('td', '', cloudflare(e)), el('td', '', e.by)));
			box.append(el('details', '', el('summary', '', c.entries.length > 1 ? `History (the last ${c.entries.length})` : 'History'),
				rows.length ? el('table', '', el('thead', '', el('tr', '', ...['When', 'Emptied', 'Cloudflare', 'By'].map((h) => el('th', '', h)))), el('tbody', '', ...rows)) : null,
				days.length ? el('p', 'os-small', 'Requests that cleared single posts, by day (UTC): ', days.map(([d, n]) => `${d.slice(5)}: ${n}`).join(', ')) : null));
		}
		return box;
	};

	const minified = (c) => {
		const box = el('section', '', el('h3', '', 'Clear the minified files from Cloudflare'));
		if (c.stale) {
			box.append(el('div', 'os-note',
				el('p', '', 'The minified files were emptied ', when(c.minify.time), ', and Cloudflare hasn’t been since. It may still hold the old ones.'),
				button('I’ve cleared them in Cloudflare', async (b) => {
					b.disabled = true;
					try { await ask('opensiddur_cache_done'); load(); } catch (e) { b.disabled = false; b.after(el('span', '', ` ${e.message}`)); }
				})));
		}
		const prefix = el('code', '', c.prefix);
		box.append(
			el('p', '', 'In Cloudflare: Caching > Configuration > Custom Purge > Prefix. This one line clears every minified file:'),
			el('div', 'os-row', prefix, copyButton('Copy', c.prefix, prefix)));
		if (c.done) box.append(el('p', 'os-small', 'You last marked them cleared ', when(c.done), '.'));

		const list = el('details', '', el('summary', '', `Each file’s address (${c.urls.length})`));
		if (!c.urls.length) list.append(el('p', 'os-small', 'There are no minified files right now.'));
		for (let i = 0; i < c.urls.length; i += CF_LIMIT) {
			const part = c.urls.slice(i, i + CF_LIMIT).join('\n');
			const pre = el('pre', '', part);
			pre.tabIndex = 0;
			const label = c.urls.length > CF_LIMIT ? `Copy ${i + 1} to ${Math.min(i + CF_LIMIT, c.urls.length)}` : 'Copy all';
			list.append(el('div', '', copyButton(label, part, pre), pre));
		}
		if (c.urls.length) list.append(el('p', 'os-small', `For Custom Purge > URL, which takes ${CF_LIMIT} at a time. Includes files that were there just before the last time the folder was emptied. The Prefix line above is surer, since it also clears copies with an older “?x” number.`));
		box.append(list);
		return box;
	};

	const pageCache = (c, tests) => {
		const box = el('section', '', el('h3', '', 'Are pages served from the cache?'));
		const s = c.settings;
		if (s.pages === false) box.append(el('p', 'os-note', 'W3TC’s page cache is turned off.'));
		if (s.home === false) box.append(el('p', 'os-note', 'W3TC is set not to cache the home page.'));
		const results = el('div', '');
		box.append(el('p', '', 'This asks for one page of each kind twice, as a visitor who isn’t logged in. It doesn’t test filtered or sorted lists (addresses with a “?”), which W3TC normally builds afresh each time.'),
			button('Test now', async (b) => {
				b.disabled = true;
				const rows = el('tbody', '');
				results.replaceChildren(el('table', '', el('thead', '', el('tr', '', el('th', '', 'Page'), el('th', '', 'From the cache?'), el('th', 'os-num', 'Seconds'))), rows));
				for (const [i, page] of tests.entries()) { // one at a time, to go easy on the server
					b.textContent = `Testing ${i + 1} of ${tests.length}…`;
					try {
						const r = await ask('opensiddur_cache_test', { page });
						const link = el('a', '', r.name);
						link.href = r.url;
						const why = [r.reason && `${r.reason}.`, !r.cached && r.cookies.length && `Sets cookies: ${r.cookies.join(', ')}.`, !r.cached && r.control && `Cache-Control: ${r.control}.`].filter(Boolean).join(' ');
						rows.append(el('tr', '', el('td', '', link), el('td', '', el('strong', '', r.cached === null ? 'Can’t tell' : r.cached ? 'Yes' : 'No'), why && `. ${why}`), el('td', 'os-num', r.seconds === null ? '–' : r.seconds.toFixed(2))));
					} catch (e) {
						rows.append(el('tr', '', el('td', '', page), el('td', '', e.message), el('td', 'os-num', '–')));
					}
				}
				const text = [...results.querySelectorAll('tr')].map((r) => [...r.children].map((x) => x.textContent).join(' | ')).join('\n');
				results.append(el('p', '', copyButton('Copy results', text, results.querySelector('table'))));
				b.textContent = 'Test again';
				b.disabled = false;
			}), results);
		return box;
	};

	const EVENTS = { failed_login: 'Failed logins', successful_login: 'Successful logins', rule_triggered: 'Firewall rules triggered', user_registration: 'Registrations', successful_logout: 'Logouts', plugin_updated: 'Plugin updates', password_reset: 'Password resets' };
	const security = () => {
		const out = el('div', '', el('p', '', 'Looking…'));
		const fold = el('details', '', el('summary', '', 'All In One Security: logins and firewall'), out);
		fold.addEventListener('toggle', async () => {
			if (!fold.open) return;
			try {
				out.replaceChildren(records(await ask('opensiddur_cache_aios')));
			} catch (error) {
				out.replaceChildren(el('p', '', error.message));
			}
		});
		return el('section', '', fold);
	};
	const records = (a) => {
		const box = el('div', '');
		if (!a.active && a.events === null) {
			box.append(el('p', '', 'The plugin isn’t active, and there are no records of its own to read.'));
			return box;
		}
		const facts = [
			a.active ? null : 'The plugin isn’t active',
			a.firewall === null ? null : a.firewall ? 'PHP firewall set up' : 'PHP firewall not set up',
			a.locked === null ? null : `${count(a.locked, 'address', 'addresses')} locked out now`,
			a.blocked === null ? null : `${a.blocked.toLocaleString()} blocked for good`,
		].filter(Boolean);
		if (facts.length) box.append(el('p', '', `${facts.join('. ')}.`));
		if (a.events === null) {
			box.append(el('p', '', 'Its audit log can’t be read.'));
		} else if (!a.events.length) {
			box.append(el('p', '', 'Its audit log has nothing from the last week.'));
		} else {
			box.append(el('table', '',
				el('thead', '', el('tr', '', el('th', '', 'Recorded'), ...['24 hours', '7 days', 'Addresses'].map((h) => el('th', 'os-num', h)))),
				el('tbody', '', ...a.events.map((e) => el('tr', '', el('td', '', EVENTS[e.type] ?? e.type.replaceAll('_', ' ')), ...[e.day, e.week, e.ips].map((n) => el('td', 'os-num', n.toLocaleString())))))));
			if (a.covers) box.append(el('p', 'os-small', 'There is too much to read a full week. This goes back to ', when(a.covers), '.'));
		}
		box.append(el('p', 'os-small', 'Counted ', when(a.time), '. Counts refresh every 5 minutes. What Cloudflare stops never gets this far.'));
		return box;
	};

	const traffic = () => {
		const out = el('div', '', el('p', '', 'Asking Cloudflare…'));
		const box = el('section', '', el('h3', '', 'Traffic, as Cloudflare counts it'), out);
		(async () => {
			try {
				const t = await ask('opensiddur_cache_traffic');
				if (t.error) throw new Error(t.error);
				const change = (a, b) => (b ? `${a > b ? '+' : a < b ? '−' : ''}${Math.abs(Math.round((a / b - 1) * 100))}%` : '–');
				const n = (x) => Math.round(x).toLocaleString();
				const hours = (s) => `${(s / 3600).toFixed(1)} h`;
				const row = (name, key, show = n) => el('tr', '', el('td', '', name), el('td', 'os-num', show(t.now[key])), el('td', 'os-num', show(t.before[key])), el('td', 'os-num', change(t.now[key], t.before[key])));
				out.replaceChildren(
					el('table', '',
						el('thead', '', el('tr', '', el('th', '', 'Requests'), ...['Last 24 h', '24 h before', 'Change'].map((h) => el('th', 'os-num', h)))),
						el('tbody', '',
							row('Reached your server', 'server'),
							row('Time your server spent on them', 'seconds', hours),
							row('Blocked or challenged', 'stopped'),
							row('Answered by Cloudflare’s cache', 'cached'),
							row('All requests', 'all'))),
					el('p', 'os-small', 'Up to ', when(t.to), '. The first two rows are the load on your site.', ...(t.busiest ? [` Busiest hour: ${n(t.busiest.count)} from `, when(t.busiest.time), '.'] : []), ' Figures are estimates, and don’t add up to the total, since some requests fit no row or more than one.'));
			} catch (error) {
				out.replaceChildren(el('p', '', error.message));
			}
		})();
		return box;
	};

	const YES = { true: 'on', false: 'off', null: 'can’t tell' };
	const details = ({ now, cache: c }) => {
		const times = (s) => [site(s) && `WordPress: ${site(s)}`, `yours: ${mine(s)}`, `server: ${utc(s)}`].filter(Boolean).map((t) => `    ${t}`);
		const f = c.details.files;
		const lines = ['Checked', ...times(now), '',
			`Minified files: ${f.path}`, ...(f.found ? [`    ${count(f.count, 'file')}, ${f.size}`, ...(f.newest ? ['    Newest:', ...times(f.newest)] : [])] : ['    not found']), '',
			'Record began', ...times(c.since),
			...(c.full ? [`Last emptied: ${what(c.full)}, by ${c.full.by}. Cloudflare ${cloudflare(c.full)}`, ...times(c.full.time)] : ['Last emptied: nothing recorded']), '',
			'W3TC settings',
			`    Page cache: ${YES[c.settings.pages]}`,
			`    Page cache for the home page: ${YES[c.settings.home]}`,
			`    Minify: ${YES[c.settings.minify]}`,
			`    Flush Cloudflare on Post Modifications: ${YES[c.settings.cf_on_edit]}`,
			`    Do not process 404 errors for static objects with WordPress: ${YES[c.settings.no404]}`, '',
			...Object.entries(c.details.lines).map(([k, v]) => `${k}: ${v}`)];
		const text = lines.join('\n');
		const pre = el('pre', '', text);
		pre.tabIndex = 0;
		return el('section', '', el('details', '', el('summary', '', 'Files and troubleshooting details'), el('div', '', copyButton('Copy all', text, pre), pre)));
	};

	const load = async () => {
		try {
			const data = await ask('opensiddur_cache_status');
			body.replaceChildren(traffic(), purges(data.cache), minified(data.cache), pageCache(data.cache, data.tests), security(), details(data),
				el('p', 'os-small', 'Checked ', when(data.now), ' on your clock', site(data.now) ? `, ${site(data.now)} on WordPress’s (${OpenSiddurCache.zone})` : '', '. Point at any time to see the others.'));
		} catch (error) {
			body.replaceChildren(el('p', '', error.message));
		}
	};
	load();
})();
