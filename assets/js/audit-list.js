(function () {
	'use strict';
	const cfg = window.vsaSeoAuditList;
	if (!cfg || !window.VsaSeoAudit) {
		return;
	}

	const pills = Array.prototype.slice.call(document.querySelectorAll('.vsa-seo-col-pill.is-none'));
	const byId = {};
	pills.forEach(function (pill) {
		const row = pill.closest('tr');
		const m = row && row.id ? row.id.match(/^post-(\d+)$/) : null;
		if (m) {
			byId[m[1]] = pill;
		}
	});
	// Only a few rows per visit, so opening the list never floods the server.
	const ids = Object.keys(byId).slice(0, 40);
	if (!ids.length) {
		return;
	}

	async function go() {
		for (let i = 0; i < ids.length; i += 3) {
			if (i > 0) {
				await window.VsaSeoAudit.sleep(2000);
			}
			const chunk = ids.slice(i, i + 3);
			try {
				const batch = await window.VsaSeoAudit.call(cfg, 'GET', 'audit/batch?ids=' + chunk.join(','));
				const saved = await window.VsaSeoAudit.scoreAndSave(cfg, batch.items, batch.context);
				saved.forEach(function (s) {
					const pill = byId[String(s.id)];
					if (!pill || s.score <= 0) {
						return;
					}
					pill.className = 'vsa-seo-col-pill ' + (s.score >= 81 ? 'is-good' : (s.score >= 51 ? 'is-ok' : 'is-poor'));
					pill.textContent = s.score + ' / 100';
				});
			} catch (e) {
				return;
			}
		}
	}
	go();
})();
