(function (window) {
	'use strict';

	/**
	 * Scores posts in the browser with the same analyzer the editor uses, then stores the result.
	 * Posts are fetched and saved a few at a time so the site is never slowed down.
	 */
	const PAUSE_MS = 1500;
	const FIREWALL_MSG = 'Your server returned a web page instead of data. A firewall or security service on your hosting may be limiting requests. Wait a few minutes, then press the button again: the audit continues where it stopped.';

	function sleep(ms) {
		return new Promise(function (resolve) { setTimeout(resolve, ms); });
	}

	async function callOnce(cfg, method, endpoint, body) {
		const opts = { method: method, headers: { 'X-WP-Nonce': cfg.nonce }, credentials: 'same-origin' };
		if (body) {
			opts.headers['Content-Type'] = 'application/json';
			opts.body = JSON.stringify(body);
		}
		// Works with pretty permalinks (/wp-json/...) and plain ones (?rest_route=...).
		const url = cfg.restUrl.indexOf('?') !== -1 ? cfg.restUrl + endpoint.replace('?', '&') : cfg.restUrl + endpoint;
		const res = await fetch(url, opts);
		const text = await res.text();
		let json = null;
		try { json = JSON.parse(text); } catch (e) { json = null; }
		if (json === null) {
			// Another plugin may print a script before our data: read the data that follows it.
			const at = text.search(/[{[]/);
			if (at > 0) {
				try { json = JSON.parse(text.slice(at)); } catch (e) { json = null; }
			}
		}
		if (json === null) {
			const err = new Error(FIREWALL_MSG);
			err.notJson = true;
			throw err;
		}
		if (!res.ok) {
			throw new Error((json && json.message) || 'Request failed');
		}
		return json;
	}

	/**
	 * One request; when the host answers with a page instead of data, waits once and tries again.
	 */
	async function call(cfg, method, endpoint, body) {
		try {
			return await callOnce(cfg, method, endpoint, body);
		} catch (err) {
			if (!err.notJson) { throw err; }
			await sleep(8000);
			return callOnce(cfg, method, endpoint, body);
		}
	}

	function scoreItem(item, ctx) {
		const isPage = item.type === 'page';
		const result = window.VsaSeoAnalyzer.analyze({
			primaryKeyword: item.primary,
			secondaryKeywords: item.secondary,
			isPillar: item.pillar,
			seoTitle: item.seoTitle,
			seoDescription: item.seoDesc,
			defaultTitleTemplate: isPage ? ctx.pageTitleTemplate : ctx.postTitleTemplate,
			defaultDescTemplate: isPage ? ctx.pageDescTemplate : ctx.postDescTemplate,
			slug: item.slug,
			contentHtml: item.content,
			siteUrl: ctx.siteUrl,
			varContext: {
				separator: ctx.separator,
				siteName: ctx.siteName,
				siteDesc: ctx.siteDesc,
				postTitle: item.title,
				content: item.content,
				excerpt: item.excerpt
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
	 * Walks through all posts. opts: mode ('unscored'|'all'), onItem(item, saved), shouldStop(), onError(err).
	 */
	async function run(cfg, opts) {
		let after = 0;
		let done = 0;
		for (;;) {
			if (opts.shouldStop && opts.shouldStop()) {
				return { done: done, stopped: true };
			}
			const batch = await call(cfg, 'GET', 'audit/batch?mode=' + (opts.mode || 'unscored') + '&limit=3&after_id=' + after);
			if (!batch.items.length) {
				return { done: done, stopped: false };
			}
			const saved = await scoreAndSave(cfg, batch.items, batch.context);
			batch.items.forEach(function (it) {
				const s = saved.find(function (x) { return x.id === it.id; }) || null;
				done++;
				if (opts.onItem) {
					opts.onItem(it, s);
				}
			});
			after = batch.last_id;
			// Gentle pace so shared hosting and firewalls are never flooded.
			await sleep(PAUSE_MS);
		}
	}

	window.VsaSeoAudit = { sleep: sleep, call: call, scoreItem: scoreItem, scoreAndSave: scoreAndSave, run: run };
})(window);
