(function (window) {
	'use strict';

	/**
	 * Scores posts in the browser with the same analyzer the editor uses, then stores the result.
	 * Posts are fetched and saved a few at a time so the site is never slowed down.
	 */
	const { request } = window.VsaSeoCommon;
	const PAUSE_MS = 1500;
	const FIREWALL_MSG = 'Your server returned a web page instead of data. A firewall or security service on your hosting may be limiting requests. Wait a few minutes, then press the button again: the audit continues where it stopped.';

	function sleep(ms) {
		return new Promise(function (resolve) { setTimeout(resolve, ms); });
	}

	/**
	 * One request; when the host answers with a page instead of data, waits once and tries again.
	 */
	async function call(cfg, method, endpoint, body) {
		try {
			return await request(cfg, method, endpoint, body);
		} catch (err) {
			if (!err.notJson) { throw err; }
			await sleep(8000);
			try {
				return await request(cfg, method, endpoint, body);
			} catch (again) {
				throw again.notJson ? new Error(FIREWALL_MSG) : again;
			}
		}
	}

	function scoreItem(item, ctx) {
		const result = window.VsaSeoAnalyzer.analyze({
			primaryKeyword: item.primary,
			secondaryKeywords: item.secondary,
			isPillar: item.pillar,
			seoTitle: item.seoTitle,
			seoDescription: item.seoDesc,
			defaultTitleTemplate: item.titleTemplate,
			defaultDescTemplate: item.descTemplate,
			slug: item.slug,
			contentHtml: item.content,
			siteUrl: ctx.siteUrl,
			varContext: {
				separator: ctx.separator,
				siteName: ctx.siteName,
				siteDesc: ctx.siteDesc,
				postTitle: item.title,
				variables: item.variables
			}
		});
		return { id: item.id, score: result.seoScore, insights: result.insightsScore };
	}

	async function scoreAndSave(cfg, items, ctx) {
		const rows = items.map(function (it) { return scoreItem(it, ctx); });
		if (!rows.length) {
			return [];
		}
		const res = await call(cfg, 'POST', 'audit/save', { items: rows });
		return res.saved || [];
	}

	/**
	 * Loads full data for the given IDs. If the group fails, loads them one by one,
	 * so one broken post never blocks the rest. Returns { items, ctx, failed }.
	 */
	async function loadItems(cfg, list) {
		const ids = list.map(function (x) { return x.id; });
		try {
			const b = await call(cfg, 'GET', 'audit/batch?ids=' + ids.join(','));
			return { items: b.items, ctx: b.context, failed: [] };
		} catch (err) {
			const out = { items: [], ctx: null, failed: [] };
			for (let i = 0; i < list.length; i++) {
				try {
					const one = await call(cfg, 'GET', 'audit/batch?ids=' + list[i].id);
					out.items = out.items.concat(one.items);
					out.ctx = one.context;
				} catch (e) {
					out.failed.push({ id: list[i].id, title: list[i].title, editLink: list[i].editLink, reason: 'The server could not send this post.' });
				}
			}
			return out;
		}
	}

	/**
	 * Walks through all posts. opts: mode ('unscored'|'all'), onItem(item, saved), onFail(info), shouldStop().
	 */
	async function run(cfg, opts) {
		let after = 0;
		let done = 0;
		for (;;) {
			if (opts.shouldStop && opts.shouldStop()) {
				return { done: done, stopped: true };
			}
			const list = await call(cfg, 'GET', 'audit/batch?ids_only=1&mode=' + (opts.mode || 'unscored') + '&limit=3&after_id=' + after);
			if (!list.last_id) {
				return { done: done, stopped: false };
			}
			after = list.last_id;
			if (!list.items.length) {
				continue; // Posts that this user may not edit.
			}
			const loaded = await loadItems(cfg, list.items);
			const rows = [];
			const ok = [];
			loaded.items.forEach(function (it) {
				try {
					rows.push(scoreItem(it, loaded.ctx));
					ok.push(it);
				} catch (e) {
					loaded.failed.push({ id: it.id, title: it.title, editLink: it.editLink, reason: 'Its content could not be analysed.' });
				}
			});
			let saved = [];
			if (rows.length) {
				const res = await call(cfg, 'POST', 'audit/save', { items: rows });
				saved = res.saved || [];
			}
			ok.forEach(function (it) {
				const s = saved.find(function (x) { return x.id === it.id; }) || null;
				done++;
				if (opts.onItem) {
					opts.onItem(it, s);
				}
			});
			loaded.failed.forEach(function (f) {
				if (opts.onFail) {
					opts.onFail(f);
				}
			});
			// Gentle pace so shared hosting and firewalls are never flooded.
			await sleep(PAUSE_MS);
		}
	}

	window.VsaSeoAudit = { sleep: sleep, call: call, scoreItem: scoreItem, scoreAndSave: scoreAndSave, run: run };
})(window);
