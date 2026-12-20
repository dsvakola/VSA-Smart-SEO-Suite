(function (window) {
	'use strict';

	/**
	 * Scores posts in the browser with the same analyzer the editor uses, then stores the result.
	 * Posts are fetched and saved a few at a time so the site is never slowed down.
	 */
	async function call(cfg, method, endpoint, body) {
		const opts = { method: method, headers: { 'X-WP-Nonce': cfg.nonce } };
		if (body) {
			opts.headers['Content-Type'] = 'application/json';
			opts.body = JSON.stringify(body);
		}
		// Works with pretty permalinks (/wp-json/...) and plain ones (?rest_route=...).
		const url = cfg.restUrl.indexOf('?') !== -1 ? cfg.restUrl + endpoint.replace('?', '&') : cfg.restUrl + endpoint;
		const res = await fetch(url, opts);
		const json = await res.json();
		if (!res.ok) {
			throw new Error((json && json.message) || 'Request failed');
		}
		return json;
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
			const batch = await call(cfg, 'GET', 'audit/batch?mode=' + (opts.mode || 'unscored') + '&limit=5&after_id=' + after);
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
		}
	}

	window.VsaSeoAudit = { call: call, scoreItem: scoreItem, scoreAndSave: scoreAndSave, run: run };
})(window);
