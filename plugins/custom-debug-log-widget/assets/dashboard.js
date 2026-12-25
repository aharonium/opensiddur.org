(() => {
	const root = document.getElementById('os-jobs');
	if (!root || !window.OpenSiddurJobs) return;

	const body = document.getElementById('os-jobs-body');
	const period = document.getElementById('os-jobs-period');
	const refresh = document.getElementById('os-jobs-refresh');
	const LIGHTS = {
		ok: ['✓', 'Running as expected'],
		warn: ['🔥', 'Some trouble'],
		down: ['☠', 'Not working'],
		unknown: ['?', 'Can’t tell'],
	};

	// The browser remembers the period last chosen
	try {
		const saved = localStorage.getItem('osJobsPeriod');
		if (saved && period.querySelector(`option[value="${CSS.escape(saved)}"]`)) period.value = saved;
	} catch (e) { /* no storage: start at two hours */ }

	const el = (tag, className, ...content) => {
		const node = document.createElement(tag);
		if (className) node.className = className;
		node.append(...content.filter((c) => c !== null && c !== ''));
		return node;
	};

	// The same moment on the site's clock (the time zone set in WordPress) and the server's
	const utc = (s) => new Date(s * 1000).toISOString().slice(0, 19).replace('T', ' ') + ' UTC';
	const site = (s) => {
		try {
			return new Date(s * 1000).toLocaleString('en-US', { timeZone: OpenSiddurJobs.zone, month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short' });
		} catch (e) {
			return ''; // a zone this browser doesn't know; the details still name it
		}
	};

	// Times are shown on the reader's own clock, with the other two when pointed at
	const when = (seconds) => {
		const d = new Date(seconds * 1000);
		const t = el('time', '', d.toLocaleString([], { weekday: 'short', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }));
		t.dateTime = d.toISOString();
		t.title = [site(seconds) && `WordPress: ${site(seconds)}`, `Server: ${utc(seconds)}`].filter(Boolean).join('\n');
		return t;
	};
	const took = (s) => (s < 90 ? `${s} s` : s < 5400 ? `${Math.round(s / 60)} min` : `${(s / 3600).toFixed(1)} h`);

	const light = (state) => {
		const [sign, words] = LIGHTS[state] ?? LIGHTS.unknown;
		const node = el('span', `os-light os-light-${state}`, sign);
		node.setAttribute('role', 'img');
		node.setAttribute('aria-label', words);
		node.title = words;
		return node;
	};

	const ask = async (action, extra = {}) => {
		const data = new FormData();
		Object.entries({ action, nonce: OpenSiddurJobs.nonce, period: period.value, ...extra }).forEach(([k, v]) => data.append(k, v));
		const response = await fetch(OpenSiddurJobs.ajaxurl, { method: 'POST', credentials: 'same-origin', body: data });
		if (response.status === 403) throw new Error('Your session has expired. Reload the Dashboard.');
		const result = await response.json();
		if (!result.success) throw new Error(result.data?.message ?? 'The server gave no answer.');
		return result.data;
	};

	const jobRow = (key, job) => {
		const facts = el('p', 'os-job-facts');
		if (job.last_success) {
			facts.append('Last success: ', when(job.last_success), job.last_took !== null ? ` (${took(job.last_took)})` : '');
		} else if (job.has_log) {
			facts.append('No success in this period.');
		}
		if (job.next) facts.append(' · Next: ', when(job.next));

		const row = el('div', 'os-job',
			light(job.state),
			el('div', 'os-job-text',
				el('p', 'os-job-name', el('strong', '', job.name), ` ${job.when}`),
				el('p', '', job.summary, ...(job.next && job.has_log ? [' since ', when(job.since)] : [])),
				facts,
			),
		);
		const text = row.lastChild;

		if (job.notes.length) {
			text.append(el('ul', 'os-job-notes', ...job.notes.map((n) => el('li', '', ...(n.time ? [when(n.time), ': '] : []), n.text))));
		}
		if (job.php && (job.php.warning || job.php.notice)) {
			facts.append(` · PHP: ${job.php.warning.toLocaleString()} warnings, ${job.php.notice.toLocaleString()} notices`);
		}
		if (job.covers) {
			text.append(el('p', 'os-job-facts', 'The log only goes back to ', when(job.covers), '.'));
		}
		if (job.has_log) {
			const button = el('button', 'button button-small', 'Show log');
			button.type = 'button';
			button.setAttribute('aria-expanded', 'false');
			button.addEventListener('click', () => showLog(key, job, row, button));
			row.append(button);
		}
		return row;
	};

	// Everything one might be asked for, as plain text to copy
	const detailsText = ({ jobs, system, now }) => {
		const mine = (s) => new Date(s * 1000).toLocaleString([], { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short' });
		const times = (s) => [site(s) && `WordPress: ${site(s)}`, `yours: ${mine(s)}`, `server: ${utc(s)}`].filter(Boolean);
		const lines = ['Checked', ...times(now).map((t) => `    ${t}`), `Period: ${period.selectedOptions[0].text}`];
		Object.values(jobs).forEach((job) => {
			lines.push('', `${job.name} (${job.when}): ${LIGHTS[job.state][1]}. ${job.summary}`);
			job.files.forEach((f) => {
				lines.push(`${f.label}: ${f.path || 'not set'}`);
				lines.push(...(f.found ? [`    Size: ${f.size || '0 B'}. Modified:`, ...times(f.modified).map((t) => `    ${t}`)] : ['    not found, or WordPress may not see it']));
				if (f.holds) lines.push(`    ${f.holds}`);
			});
		});
		lines.push('', 'System', ...Object.entries(system).map(([k, v]) => `${k}: ${v}`));
		return lines.join('\n');
	};

	const detailsBox = (data) => {
		const pre = el('pre', '', detailsText(data));
		pre.tabIndex = 0;
		const copy = el('button', 'button button-small', 'Copy all');
		copy.type = 'button';
		copy.addEventListener('click', async () => {
			try {
				await navigator.clipboard.writeText(pre.textContent);
				copy.textContent = 'Copied';
			} catch (e) {
				getSelection().selectAllChildren(pre);
				copy.textContent = 'Selected: press Ctrl+C';
			}
			setTimeout(() => { copy.textContent = 'Copy all'; }, 3000);
		});
		const box = el('details', 'os-details', el('summary', '', 'Files and troubleshooting details'), el('div', 'os-log', copy, pre));
		box.open = detailsOpen;
		box.addEventListener('toggle', () => { detailsOpen = box.open; });
		return box;
	};
	let detailsOpen = false;

	const showLog = async (key, job, row, button) => {
		if (row.nextSibling?.classList?.contains('os-log')) {
			row.nextSibling.remove();
			button.textContent = 'Show log';
			button.setAttribute('aria-expanded', 'false');
			return;
		}
		button.disabled = true;
		try {
			const log = await ask('opensiddur_jobs_log', { job: key });
			const pre = el('pre', '', log.text || 'Nothing in this period.');
			pre.tabIndex = 0;
			row.after(el('div', 'os-log',
				el('p', '', `${job.log} (${job.size}). Times in the log are UTC.`,
					log.left_out ? ` ${log.left_out.toLocaleString()} earlier lines are left out.` : ''),
				pre));
			pre.scrollTop = pre.scrollHeight;
			button.textContent = 'Hide log';
			button.setAttribute('aria-expanded', 'true');
		} catch (error) {
			row.after(el('div', 'os-log', el('p', '', error.message)));
		}
		button.disabled = false;
	};

	const load = async () => {
		refresh.disabled = true;
		try {
			const data = await ask('opensiddur_jobs_status');
			const { jobs, extras, now } = data;
			const states = Object.values(jobs).map((j) => j.state);
			const worst = ['down', 'warn', 'unknown', 'ok'].find((s) => states.includes(s)) ?? 'unknown';
			const words = {
				ok: 'Everything is running as expected.',
				warn: 'Running, with some trouble along the way.',
				down: 'Something is not working.',
				unknown: 'Some logs can’t be read.',
			}[worst];
			body.replaceChildren(
				el('div', 'os-overall', light(worst), el('p', '', el('strong', '', words))),
				...Object.entries(jobs).map(([key, job]) => jobRow(key, job)),
				el('ul', 'os-extras', ...extras.map((x) => el('li', x.bad ? 'os-bad' : '', `${x.label}: `, ...(x.time ? [when(x.time), ' '] : []), x.text))),
				detailsBox(data),
				el('p', 'os-job-facts', 'Checked ', when(now), ' on your clock', site(now) ? `, ${site(now)} on WordPress’s (${OpenSiddurJobs.zone})` : '', '. Point at any time to see all three.'),
			);
		} catch (error) {
			body.replaceChildren(el('p', 'os-bad', error.message));
		}
		refresh.disabled = false;
	};

	period.addEventListener('change', () => {
		try { localStorage.setItem('osJobsPeriod', period.value); } catch (e) { /* not remembered */ }
		load();
	});
	refresh.addEventListener('click', load);
	load();
})();
