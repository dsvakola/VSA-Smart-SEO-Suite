(function () {
	'use strict';

	const cfg = window.vsaSeoAdminData || {};
	const root = document.getElementById('vsa-seo-admin-root');
	const wrap = document.querySelector('.vsa-seo-wrap');
	const banner = document.getElementById('vsa-seo-notice-banner');
	const bannerText = document.getElementById('vsa-seo-notice-text');
	const bannerClose = document.getElementById('vsa-seo-notice-close');

	if (!root || !wrap) {
		return;
	}

	const state = {
		activeTab: wrap.getAttribute('data-active-tab') || 'dashboard',
		filterCat: 'all',
		searchTerm: '',
		modules: Object.assign({}, cfg.modules || {}),
		general: Object.assign({}, cfg.general || {}),
		titles: Object.assign({}, cfg.titles || {}),
		related: Object.assign({}, cfg.related || {}),
		stats: Object.assign({}, cfg.stats || {}),
		statsReport: { loaded: false, loading: false, data: null, error: '' },
		statsDays: 30,
		audit: Object.assign({}, cfg.audit || {}),
		auditUi: { summary: null, loading: false, running: false, stop: false, done: 0, mode: 'unscored', log: [], issues: null, issuesPage: 1, preview: null, busy: false, error: '', failed: [] },
		integrations: Object.assign({}, cfg.integrations || {}),
		roles: cloneRoles(cfg.roles || {}),
		indexnowKey: cfg.indexnowKey || '',
		indexnowCheckedKey: '',
		indexnowBlockedKey: '',
		indexnowLog: Array.isArray(cfg.indexnowLog) ? cfg.indexnowLog : [],
		indexnowUrls: '',
		redirectsData: { items: [], total: 0, page: 1, pages: 1, loaded: false, search: '' },
		redirectForm: { id: 0, source_url: '', match_type: 'exact', destination_url: '', status_code: 301, status: 'active' },
		csvImportText: '',
		logs404Data: { items: [], total: 0, page: 1, pages: 1, loaded: false, search: '', orderby: 'last_seen' },
		quickRedirect: null,
		wizardStep: 1,
		importDetect: null,
		importStatus: { running: false, progress: 0, message: '' },
		isSaving: false,
		lastFocusedInput: null
	};

	const snapshots = {
		modules: JSON.stringify(state.modules),
		general: JSON.stringify(state.general),
		titles: JSON.stringify(state.titles),
		related: JSON.stringify(state.related),
		stats: JSON.stringify(state.stats),
		audit: JSON.stringify(state.audit),
		integrations: JSON.stringify(state.integrations),
		roles: JSON.stringify(state.roles)
	};

	function cloneRoles(rolesObj) {
		const out = {};
		Object.keys(rolesObj).forEach(function (slug) {
			out[slug] = {
				name: rolesObj[slug].name,
				caps: Object.assign({}, rolesObj[slug].caps)
			};
		});
		return out;
	}

	function h(tag, attrs, children) {
		const node = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (key) {
				const val = attrs[key];
				if (key === 'className') {
					node.className = val;
				} else if (key === 'checked' || key === 'disabled' || key === 'selected' || key === 'hidden') {
					node[key] = Boolean(val);
				} else if (key.indexOf('on') === 0 && typeof val === 'function') {
					node.addEventListener(key.slice(2).toLowerCase(), val);
				} else if (val !== null && val !== undefined) {
					node.setAttribute(key, String(val));
				}
			});
		}
		if (Array.isArray(children)) {
			children.forEach(function (child) {
				if (child === null || child === undefined || child === false) {
					return;
				}
				if (typeof child === 'string' || typeof child === 'number') {
					node.appendChild(document.createTextNode(String(child)));
				} else {
					node.appendChild(child);
				}
			});
		} else if (typeof children === 'string' || typeof children === 'number') {
			node.appendChild(document.createTextNode(String(children)));
		} else if (children instanceof Node) {
			node.appendChild(children);
		}
		return node;
	}

	function showNotice(message, isError) {
		if (!banner || !bannerText) {
			return;
		}
		bannerText.textContent = message;
		banner.classList.toggle('is-error', Boolean(isError));
		banner.hidden = false;
		window.scrollTo({ top: 0, behavior: 'smooth' });
	}

	if (bannerClose) {
		bannerClose.addEventListener('click', function () {
			banner.hidden = true;
		});
	}

	function restUrl(endpoint) {
		// Works with pretty permalinks (/wp-json/...) and plain ones (?rest_route=...).
		return cfg.restUrl.indexOf('?') !== -1 ? cfg.restUrl + endpoint.replace('?', '&') : cfg.restUrl + endpoint;
	}

	async function readJson(res) {
		const text = await res.text();
		try { return JSON.parse(text); } catch (e) { /* fall through */ }
		// Another plugin may print a script before our data: read the data that follows it.
		const at = text.search(/[{[]/);
		if (at > 0) {
			try { return JSON.parse(text.slice(at)); } catch (e) { /* fall through */ }
		}
		throw new Error('Your server returned a web page instead of data. Another plugin or a firewall may be interfering. Please try again in a few minutes.');
	}

	async function apiGet(endpoint) {
		const res = await fetch(restUrl(endpoint), {
			headers: { 'X-WP-Nonce': cfg.nonce }
		});
		const json = await readJson(res);
		if (!res.ok) {
			throw new Error((json && json.message) || cfg.i18n.error);
		}
		return json;
	}

	async function apiDelete(endpoint) {
		const res = await fetch(restUrl(endpoint), {
			method: 'DELETE',
			headers: { 'X-WP-Nonce': cfg.nonce }
		});
		const json = await readJson(res);
		if (!res.ok) {
			throw new Error((json && json.message) || cfg.i18n.error);
		}
		return json;
	}

	async function apiPost(endpoint, payload) {
		const res = await fetch(restUrl(endpoint), {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify(payload)
		});
		const json = await readJson(res);
		if (!res.ok) {
			throw new Error((json && json.message) || cfg.i18n.error);
		}
		return json;
	}

	async function saveSection(section) {
		if (state.isSaving) {
			return;
		}
		state.isSaving = true;
		render();

		try {
			const res = await apiPost('settings', {
				section: section,
				data: state[section]
			});
			if (res && res.data) {
				state[section] = Object.assign({}, res.data);
			}
			snapshots[section] = JSON.stringify(state[section]);
			showNotice((res && res.message) || cfg.i18n.saved, false);
		} catch (err) {
			showNotice(err.message || cfg.i18n.error, true);
		} finally {
			state.isSaving = false;
			render();
		}
	}

	async function saveRoles(action) {
		if (state.isSaving) {
			return;
		}
		state.isSaving = true;
		render();

		try {
			const payload = { action: action || 'save' };
			if (action !== 'reset') {
				const matrix = {};
				Object.keys(state.roles).forEach(function (slug) {
					matrix[slug] = state.roles[slug].caps;
				});
				payload.roles = matrix;
			}
			const res = await apiPost('roles', payload);
			if (res && res.roles) {
				state.roles = cloneRoles(res.roles);
			}
			snapshots.roles = JSON.stringify(state.roles);
			showNotice((res && res.message) || cfg.i18n.saved, false);
		} catch (err) {
			showNotice(err.message || cfg.i18n.error, true);
		} finally {
			state.isSaving = false;
			render();
		}
	}

	function isSectionDirty(section) {
		return JSON.stringify(state[section]) !== snapshots[section];
	}

	function buildActionBar(section, onSave, extraButtons) {
		const dirty = isSectionDirty(section);
		const btnLabel = state.isSaving ? cfg.i18n.saving : cfg.i18n.saveChanges;
		const children = [];

		if (Array.isArray(extraButtons)) {
			extraButtons.forEach(function (b) {
				children.push(b);
			});
		}

		children.push(
			h('button', {
				type: 'button',
				className: 'button button-primary button-large',
				disabled: state.isSaving || !dirty,
				onClick: onSave
			}, btnLabel)
		);

		return h('div', { className: 'vsa-seo-actions-bar' }, children);
	}

	function renderDashboardTab() {
		const categories = [
			{ id: 'all', label: 'All Modules' },
			{ id: 'on_page', label: 'On-Page SEO' },
			{ id: 'technical', label: 'Technical & Schema' },
			{ id: 'integrations', label: 'Integrations (Opt-In)' },
			{ id: 'tools', label: 'Tools' }
		];

		const catalog = Array.isArray(cfg.catalog) ? cfg.catalog : [];
		const filtered = catalog.filter(function (mod) {
			const matchCat = state.filterCat === 'all' || mod.category === state.filterCat;
			const q = state.searchTerm.trim().toLowerCase();
			const matchQuery = !q ||
				mod.name.toLowerCase().indexOf(q) !== -1 ||
				mod.description.toLowerCase().indexOf(q) !== -1;
			return matchCat && matchQuery;
		});

		const filterBar = h('div', { className: 'vsa-seo-filter-bar' }, [
			h('div', { className: 'vsa-seo-filter-pills' }, categories.map(function (cat) {
				return h('button', {
					type: 'button',
					className: 'vsa-seo-pill' + (state.filterCat === cat.id ? ' is-active' : ''),
					onClick: function () {
						state.filterCat = cat.id;
						render();
					}
				}, cat.label);
			})),
			h('input', {
				type: 'search',
				className: 'vsa-seo-search-input',
				placeholder: 'Filter modules...',
				value: state.searchTerm,
				onInput: function (e) {
					state.searchTerm = e.target.value;
					render();
				}
			})
		]);

		const grid = h('div', { className: 'vsa-seo-module-grid' }, filtered.map(function (mod) {
			const enabled = Boolean(state.modules[mod.id]);

			return h('div', {
				className: 'vsa-seo-module-card' + (enabled ? ' is-enabled' : '')
			}, [
				h('div', { className: 'vsa-seo-module-top' }, [
					h('div', null, [
						h('h3', { className: 'vsa-seo-module-title' }, mod.name),
						h('p', { className: 'vsa-seo-module-desc' }, mod.description)
					]),
					h('label', { className: 'vsa-seo-switch', 'aria-label': 'Toggle ' + mod.name }, [
						h('input', {
							type: 'checkbox',
							checked: enabled,
							onChange: function (e) {
								state.modules[mod.id] = e.target.checked;
								render();
							}
						}),
						h('span', { className: 'vsa-seo-slider' })
					])
				]),
				h('div', { className: 'vsa-seo-module-meta' }, [
					h('span', null, enabled ? 'Enabled' : 'Disabled'),
					mod.ready ? null : h('span', { className: 'vsa-seo-status-chip is-planned' }, 'Coming soon')
				])
			]);
		}));

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Modular SEO Control Center'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Enable only the SEO capabilities your site needs. Zero locked features, zero paid tiers.')
				])
			]),
			filterBar,
			grid,
			buildActionBar('modules', function () { saveSection('modules'); })
		]);
	}

	function textField(section, key, label, help, type) {
		const id = 'vsa-field-' + section + '-' + key;
		return h('div', { className: 'vsa-seo-field' }, [
			h('label', { for: id }, label),
			h('div', null, [
				h('input', {
					id: id,
					type: type || 'text',
					value: state[section][key] || '',
					onFocus: function (e) {
						state.lastFocusedInput = { section: section, key: key, el: e.target };
					},
					onInput: function (e) {
						state[section][key] = type === 'number' ? Number(e.target.value) : e.target.value;
						updateSaveButtonState(section);
					}
				}),
				help ? h('p', { className: 'vsa-seo-help' }, help) : null
			])
		]);
	}

	function checkboxField(section, key, label, desc) {
		const id = 'vsa-chk-' + section + '-' + key;
		return h('div', { className: 'vsa-seo-field' }, [
			h('label', { for: id }, label),
			h('div', null, [
				h('label', { style: 'font-weight:400; display:flex; align-items:center; gap:8px;' }, [
					h('input', {
						id: id,
						type: 'checkbox',
						checked: Boolean(state[section][key]),
						onChange: function (e) {
							state[section][key] = e.target.checked;
							updateSaveButtonState(section);
						}
					}),
					desc
				])
			])
		]);
	}

	function mediaField(section, key, label, help) {
		const id = 'vsa-media-' + section + '-' + key;
		return h('div', { className: 'vsa-seo-field' }, [
			h('label', { for: id }, label),
			h('div', null, [
				h('div', { className: 'vsa-seo-media-row' }, [
					h('input', {
						id: id,
						type: 'url',
						value: state[section][key] || '',
						onInput: function (e) {
							state[section][key] = e.target.value;
							updateSaveButtonState(section);
						}
					}),
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: function () {
							if (!window.wp || !window.wp.media) {
								return;
							}
							const frame = window.wp.media({
								title: cfg.i18n.selectLogo,
								button: { text: cfg.i18n.useImage },
								multiple: false
							});
							frame.on('select', function () {
								const attachment = frame.state().get('selection').first().toJSON();
								if (attachment && attachment.url) {
									state[section][key] = attachment.url;
									render();
								}
							});
							frame.open();
						}
					}, 'Select Image')
				]),
				help ? h('p', { className: 'vsa-seo-help' }, help) : null
			])
		]);
	}

	function updateSaveButtonState(section) {
		const btn = root.querySelector('.vsa-seo-actions-bar .button-primary');
		if (btn) {
			btn.disabled = state.isSaving || !isSectionDirty(section);
		}
	}

	function renderGeneralTab() {
		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'General Settings'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Configure site identity, breadcrumbs, image SEO fallbacks, sitemap limits, and database pruning.')
				])
			]),
			h('div', { className: 'vsa-seo-form-grid' }, [
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Site Identity & Knowledge Graph'),
					h('div', { className: 'vsa-seo-field' }, [
						h('label', { for: 'vsa-site-type' }, 'Site Represents'),
						h('select', {
							id: 'vsa-site-type',
							onChange: function (e) {
								state.general.site_type = e.target.value;
								render();
							}
						}, [
							h('option', { value: 'organization', selected: state.general.site_type === 'organization' }, 'Organization / Academy / Business'),
							h('option', { value: 'person', selected: state.general.site_type === 'person' }, 'Person / Personal Blog')
						])
					]),
					state.general.site_type === 'organization'
						? textField('general', 'organization_name', 'Organization Name', 'Displayed in Organization JSON-LD Schema.')
						: textField('general', 'person_name', 'Person Name', 'Displayed in Person JSON-LD Schema.'),
					mediaField('general', 'organization_logo', 'Site Logo URL', 'Recommended square or wide PNG/WebP for Schema.'),
					textField('general', 'social_facebook', 'Facebook Page URL', '', 'url'),
					textField('general', 'social_twitter', 'X / Twitter Profile URL', '', 'url'),
					textField('general', 'social_youtube', 'YouTube Channel URL', '', 'url'),
					textField('general', 'social_linkedin', 'LinkedIn Profile / Company URL', '', 'url')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Breadcrumbs & Image SEO'),
					textField('general', 'breadcrumbs_separator', 'Breadcrumb Separator', 'Example: › or / or »'),
					textField('general', 'breadcrumbs_home_label', 'Home Label'),
					textField('general', 'breadcrumbs_prefix', 'Breadcrumb Prefix', 'Optional text displayed before Home.'),
					checkboxField('general', 'breadcrumbs_show_current', 'Show Current Page', 'Append the active post or page title at the end of breadcrumbs.'),
					checkboxField('general', 'image_auto_alt', 'Auto Image Alt Fallback', 'Fill empty image alt attributes at runtime using template below.'),
					textField('general', 'image_alt_template', 'Alt Attribute Template', 'Supports %title%, %sitename%, %category%, %filename%.'),
					checkboxField('general', 'image_auto_title', 'Auto Image Title Fallback', 'Fill empty image title attributes at runtime.'),
					textField('general', 'image_title_template', 'Title Attribute Template')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Performance, Shared Hosting & Privacy'),
					textField('general', 'sitemap_items_per_page', 'URLs per Sitemap Page', '100 to 5000 (1000 recommended for shared cPanel hosting).', 'number'),
					checkboxField('general', 'sitemap_include_images', 'Include Images in Sitemaps', 'Attach post image metadata inside XML sitemaps.'),
					checkboxField('general', 'redirect_auto_post_slug', 'Auto-Redirect on Slug Change', 'Automatically create a 301 redirect when a published post slug changes.'),
					checkboxField('general', 'monitor_404_ignore_assets', 'Ignore Static Assets in 404 Log', 'Skip missing .jpg/.png/.css/.js/.map requests to save database space.'),
					textField('general', 'monitor_404_retention_days', '404 Log Retention (Days)', 'Daily cron removes 404 entries older than this.', 'number'),
					textField('general', 'monitor_404_max_rows', '404 Log Max Rows', 'Upper row cap enforced daily so shared hosting DBs never bloat.', 'number'),
					checkboxField('general', 'indexnow_auto_ping', 'Auto-Submit to IndexNow', 'Opt-in: notify IndexNow when posts are published or updated.'),
					checkboxField('general', 'delete_data_on_uninstall', 'Remove Data on Uninstall', 'Delete all plugin tables, options, and post meta when the plugin is uninstalled.')
				])
			]),
			buildActionBar('general', function () { saveSection('general'); })
		]);
	}

	function variableButtons(section, key) {
		const tags = Object.keys(cfg.variables || {});
		return h('div', { className: 'vsa-seo-var-bar' }, tags.map(function (tag) {
			return h('button', {
				type: 'button',
				className: 'vsa-seo-var-btn',
				title: cfg.variables[tag],
				onClick: function () {
					const input = document.getElementById('vsa-field-' + section + '-' + key);
					const cur = String(state[section][key] || '');
					if (input && typeof input.selectionStart === 'number') {
						const start = input.selectionStart;
						const end = input.selectionEnd;
						state[section][key] = cur.slice(0, start) + tag + cur.slice(end);
						render();
						const updated = document.getElementById('vsa-field-' + section + '-' + key);
						if (updated) {
							updated.focus();
							updated.setSelectionRange(start + tag.length, start + tag.length);
						}
					} else {
						state[section][key] = (cur ? cur + ' ' : '') + tag;
						render();
					}
				}
			}, tag);
		}));
	}

	function templateField(key, label, isTextarea) {
		const id = 'vsa-field-titles-' + key;
		return h('div', { className: 'vsa-seo-field' }, [
			h('label', { for: id }, label),
			h('div', null, [
				isTextarea
					? h('textarea', {
						id: id,
						rows: 2,
						onInput: function (e) {
							state.titles[key] = e.target.value;
							updateSaveButtonState('titles');
						}
					}, state.titles[key] || '')
					: h('input', {
						id: id,
						type: 'text',
						value: state.titles[key] || '',
						onInput: function (e) {
							state.titles[key] = e.target.value;
							updateSaveButtonState('titles');
						}
					}),
				variableButtons('titles', key)
			])
		]);
	}

	function renderTitlesTab() {
		const separators = ['-', '|', '•', '›', '»', '/', '—'];

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Titles, Meta & Social Cards'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Click any variable tag below an input to insert dynamic values into your global SEO templates.')
				])
			]),
			h('div', { className: 'vsa-seo-form-grid' }, [
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Global Separator & Homepage'),
					h('div', { className: 'vsa-seo-field' }, [
						h('label', null, 'Title Separator'),
						h('div', { className: 'vsa-seo-sep-group' }, separators.map(function (sep) {
							return h('button', {
								type: 'button',
								className: 'vsa-seo-sep-btn' + (state.titles.separator === sep ? ' is-active' : ''),
								onClick: function () {
									state.titles.separator = sep;
									render();
								}
							}, sep);
						}))
					]),
					templateField('home_title', 'Homepage Title', false),
					templateField('home_description', 'Homepage Meta Description', true)
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Posts & Pages'),
					templateField('post_title', 'Single Post Title', false),
					templateField('post_description', 'Single Post Meta Description', true),
					checkboxField('titles', 'post_noindex', 'Noindex Posts by Default', 'Discourage search engines from indexing Posts globally (not recommended).'),
					templateField('page_title', 'Single Page Title', false),
					templateField('page_description', 'Single Page Meta Description', true),
					checkboxField('titles', 'page_noindex', 'Noindex Pages by Default', 'Discourage search engines from indexing Pages globally.'),
					checkboxField('titles', 'utility_noindex', 'Noindex Cart, Checkout, Account & Thank-You Pages', 'Keeps WooCommerce cart, checkout and account pages, and pages whose slug starts with "thanks" or "thank-you", out of search results and sitemaps.')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Taxonomies, Archives & Social Cards'),
					templateField('category_title', 'Category Archive Title', false),
					checkboxField('titles', 'category_noindex', 'Noindex Category Archives', 'Add noindex to category archives.'),
					templateField('tag_title', 'Tag Archive Title', false),
					checkboxField('titles', 'tag_noindex', 'Noindex Tag Archives', 'Recommended to avoid thin duplicate tag pages.'),
					templateField('author_title', 'Author Archive Title', false),
					checkboxField('titles', 'author_noindex', 'Noindex Author Archives', 'Recommended for single-author sites.'),
					checkboxField('titles', 'og_enabled', 'Open Graph Meta Tags', 'Output Facebook / LinkedIn / WhatsApp Open Graph tags.'),
					checkboxField('titles', 'twitter_enabled', 'X / Twitter Cards', 'Output Twitter Card meta tags.'),
					mediaField('titles', 'default_social_image', 'Default Social Share Image', 'Used when a post has no featured image or custom social image.')
				])
			]),
			buildActionBar('titles', function () { saveSection('titles'); })
		]);
	}

	function svgEl(tag, attrs, children) {
		const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (attrs[k] !== null && attrs[k] !== undefined) {
				node.setAttribute(k, String(attrs[k]));
			}
		});
		(children || []).forEach(function (c) { if (c) { node.appendChild(c); } });
		return node;
	}

	function fmtNum(n) {
		return Number(n || 0).toLocaleString();
	}

	function decodePath(p) {
		try { return decodeURIComponent(p); } catch (e) { return p; }
	}

	async function loadStatsReport() {
		if (state.statsReport.loading) { return; }
		state.statsReport.loading = true;
		render();
		try {
			const res = await apiGet('stats/report?days=' + state.statsDays);
			state.statsReport = { loaded: true, loading: false, data: res, error: '' };
		} catch (err) {
			state.statsReport = { loaded: true, loading: false, data: null, error: err.message || cfg.i18n.error };
		}
		render();
	}

	function statsLineChart(daily, series) {
		const w = 900;
		const hgt = 230;
		const padL = 48;
		const padR = 16;
		const padT = 16;
		const padB = 30;
		if (!Array.isArray(daily) || daily.length < 2) {
			return h('p', { className: 'vsa-seo-help' }, 'Choose a range of 7 days or more to see the trend.');
		}
		let maxV = 1;
		series.forEach(function (sr) { daily.forEach(function (d) { maxV = Math.max(maxV, Number(d[sr.key] || 0)); }); });
		// Round the top of the axis up so the 4 grid steps are whole numbers.
		maxV = Math.max(4, Math.ceil(maxV / 4) * 4);
		const stepX = (w - padL - padR) / (daily.length - 1);
		const xOf = function (i) { return Math.round(padL + i * stepX); };
		const yOf = function (v) { return Math.round(hgt - padB - (v / maxV) * (hgt - padT - padB)); };
		const svg = svgEl('svg', { viewBox: '0 0 ' + w + ' ' + hgt, role: 'img', 'aria-label': 'Daily trend', style: 'width:100%;height:auto;background:#fff;border:1px solid #e2e8f0;border-radius:8px;' });
		[0, 0.25, 0.5, 0.75, 1].forEach(function (f) {
			const y = yOf(maxV * f);
			svg.appendChild(svgEl('line', { x1: padL, y1: y, x2: w - padR, y2: y, stroke: '#eef2f7', 'stroke-width': 1 }));
			const t = svgEl('text', { x: padL - 6, y: y + 4, 'text-anchor': 'end', 'font-size': 11, fill: '#64748b' });
			t.textContent = fmtNum(Math.round(maxV * f));
			svg.appendChild(t);
		});
		const ticks = daily.length <= 8 ? daily.map(function (d, i) { return i; }) : [0, Math.round((daily.length - 1) / 3), Math.round(2 * (daily.length - 1) / 3), daily.length - 1];
		ticks.forEach(function (i) {
			const t = svgEl('text', { x: xOf(i), y: hgt - 9, 'text-anchor': i === 0 ? 'start' : (i === daily.length - 1 ? 'end' : 'middle'), 'font-size': 11, fill: '#64748b' });
			t.textContent = daily[i].date;
			svg.appendChild(t);
		});
		series.forEach(function (sr, si) {
			const pts = daily.map(function (d, i) { return xOf(i) + ',' + yOf(Number(d[sr.key] || 0)); }).join(' ');
			if (si === 0) {
				svg.appendChild(svgEl('polygon', { fill: sr.color, 'fill-opacity': 0.08, points: xOf(0) + ',' + yOf(0) + ' ' + pts + ' ' + xOf(daily.length - 1) + ',' + yOf(0) }));
			}
			svg.appendChild(svgEl('polyline', { fill: 'none', stroke: sr.color, 'stroke-width': 2.5, 'stroke-linejoin': 'round', points: pts }));
			daily.forEach(function (d, i) {
				const dot = svgEl('circle', { cx: xOf(i), cy: yOf(Number(d[sr.key] || 0)), r: daily.length > 60 ? 1.5 : 3, fill: sr.color });
				const tip = svgEl('title');
				tip.textContent = d.date + ' - ' + sr.label + ': ' + fmtNum(d[sr.key]);
				dot.appendChild(tip);
				svg.appendChild(dot);
			});
		});
		return h('div', null, [
			h('div', { style: 'display:flex;gap:16px;margin-bottom:8px;flex-wrap:wrap;' }, series.map(function (sr) {
				return h('span', { style: 'display:inline-flex;align-items:center;gap:6px;font-size:13px;' }, [
					h('span', { style: 'width:14px;height:3px;border-radius:2px;background:' + sr.color + ';display:inline-block;' }),
					sr.label
				]);
			})),
			svg
		]);
	}

	function statsCard(label, value, prev, color, help) {
		let delta = null;
		if (typeof prev === 'number' && prev > 0) {
			const pct = ((value - prev) / prev) * 100;
			delta = h('span', { style: 'font-size:12px;font-weight:600;margin-left:8px;color:' + (Math.abs(pct) < 0.05 ? '#64748b' : (pct > 0 ? '#15803d' : '#b91c1c')) }, (pct > 0 ? '\u25B2 ' : (pct < 0 ? '\u25BC ' : '')) + Math.abs(pct).toFixed(1) + '%');
		}
		return h('div', { className: 'vsa-seo-section-card' }, [
			h('div', { className: 'vsa-seo-help' }, label),
			h('div', null, [h('strong', { style: 'font-size:26px;color:' + color + ';' }, fmtNum(value)), delta]),
			h('div', { className: 'vsa-seo-help' }, help || (typeof prev === 'number' ? 'Previous period: ' + fmtNum(prev) : ''))
		]);
	}

	function statsBars(title, rows, labelFn, empty) {
		const max = rows.reduce(function (m, r) { return Math.max(m, r.hits); }, 1);
		const total = rows.reduce(function (t, r) { return t + r.hits; }, 0) || 1;
		return h('div', { className: 'vsa-seo-section-card vsa-seo-stats-block' }, [
			h('h3', null, title),
			rows.length ? h('div', { className: 'vsa-seo-stats-bars' }, rows.map(function (r) {
				return h('div', { className: 'vsa-seo-stats-bar' }, [
					h('div', { className: 'vsa-seo-stats-bar-fill', style: 'width:' + Math.max(2, Math.round((r.hits / max) * 100)) + '%' }),
					h('span', { className: 'vsa-seo-stats-bar-label' }, labelFn ? labelFn(r) : r.item),
					h('span', { className: 'vsa-seo-stats-bar-value' }, fmtNum(r.hits) + ' \u00B7 ' + Math.round((r.hits / total) * 100) + '%')
				]);
			})) : h('p', { className: 'vsa-seo-help' }, empty || 'No data for this period yet.')
		]);
	}

	function renderStatisticsTab() {
		const enabled = Boolean(state.modules.statistics);
		if (enabled && !state.statsReport.loaded && !state.statsReport.loading) {
			loadStatsReport();
		}
		const rep = state.statsReport.data;
		let regionNames = null;
		try { regionNames = new Intl.DisplayNames(['en'], { type: 'region' }); } catch (e) { regionNames = null; }
		const site = window.location.origin;

		const ranges = [[1, 'Today'], [7, '7 days'], [30, '30 days'], [90, '90 days'], [365, '12 months']];

		const settingsCard = h('div', { className: 'vsa-seo-section-card', style: 'margin-top:18px;' }, [
			h('h3', null, 'Statistics Settings'),
			h('div', { className: 'vsa-seo-field' }, [
				h('label', null, 'Module'),
				h('div', null, [
					h('label', { style: 'font-weight:400;display:flex;align-items:center;gap:8px;' }, [
						h('input', {
							type: 'checkbox', checked: enabled,
							onChange: function (e) {
								state.modules.statistics = e.target.checked;
								state.statsReport.loaded = false;
								saveSection('modules');
							}
						}),
						enabled ? 'Counting visits is ON' : 'Counting visits is OFF (tick to switch on)'
					])
				])
			]),
			checkboxField('stats', 'exclude_logged_in', 'Ignore Logged-in Users', 'Do not count your own visits or those of other logged-in users (recommended).'),
			checkboxField('stats', 'respect_dnt', 'Respect "Do Not Track"', 'Skip visitors whose browser sends a Do Not Track signal.'),
			textField('stats', 'retention_days', 'Keep Statistics For (days)', 'Older daily totals are deleted automatically. 30 to 1825 days; default 400.', 'number'),
			buildActionBar('stats', function () { saveSection('stats'); })
		]);

		const header = h('div', { className: 'vsa-seo-panel-header' }, [
			h('div', null, [
				h('h2', null, 'Website Statistics'),
				h('p', { className: 'vsa-seo-panel-desc' }, 'Cookie-free visitor statistics counted on your own server. No personal data is stored, and it works with page caching. Bots and crawlers are filtered out.')
			]),
			enabled ? h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap;' }, ranges.map(function (r) {
				return h('button', {
					type: 'button',
					className: 'button ' + (state.statsDays === r[0] ? 'button-primary' : 'button-secondary'),
					onClick: function () { state.statsDays = r[0]; state.statsReport.loaded = false; loadStatsReport(); }
				}, r[1]);
			}).concat([h('button', { type: 'button', className: 'button button-secondary', onClick: function () { state.statsReport.loaded = false; loadStatsReport(); } }, 'Refresh')])) : null
		]);

		if (!enabled) {
			return h('section', { className: 'vsa-seo-panel' }, [
				header,
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Start counting your visitors'),
					h('p', null, 'Switch on Website Statistics to see page views, unique visitors, your most-read pages, where visitors come from (Google, Bing, social media, other websites), their devices and browsers, and broken links (404) over time.'),
					h('p', { className: 'vsa-seo-help' }, 'Privacy: no cookies, no IP addresses stored, nothing sent to other companies. Statistics start from the moment you switch it on.'),
					h('button', {
						type: 'button', className: 'button button-primary',
						onClick: function () { state.modules.statistics = true; state.statsReport.loaded = false; saveSection('modules'); }
					}, 'Switch on Website Statistics')
				]),
				settingsCard
			]);
		}

		const body = [];
		if (state.statsReport.loading && !rep) {
			body.push(h('p', null, 'Loading statistics...'));
		}
		if (state.statsReport.error) {
			body.push(h('div', { className: 'notice notice-warning inline' }, [h('p', null, state.statsReport.error)]));
		}
		if (rep && rep.summary) {
			const s = rep.summary;
			const pv = rep.previous || {};
			body.push(h('p', { className: 'vsa-seo-help', style: 'margin:0 0 12px;' }, 'Period: ' + rep.range.start + ' to ' + rep.range.end + ' (compared with the previous ' + rep.days + ' days). Today so far: ' + fmtNum(rep.today.views) + ' views, ' + fmtNum(rep.today.visitors) + ' visitors.'));
			body.push(h('div', { className: 'vsa-seo-stats-cards' }, [
				statsCard('Page Views', s.views, pv.views, '#1d4ed8'),
				statsCard('Unique Visitors', s.visitors, pv.visitors, '#0f766e'),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('div', { className: 'vsa-seo-help' }, 'Views per Visitor'),
					h('div', null, [h('strong', { style: 'font-size:26px;color:#7c3aed;' }, s.visitors ? (s.views / s.visitors).toFixed(2) : '0')]),
					h('div', { className: 'vsa-seo-help' }, pv.visitors ? 'Previous period: ' + (pv.views / pv.visitors).toFixed(2) : '')
				]),
				statsCard('Visits from Search Engines', s.search, pv.search, '#b45309'),
				statsCard('404 Errors Seen', s.notfound, pv.notfound, '#b91c1c')
			]));
			body.push(h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:18px;' }, [
				h('h3', null, 'Views and Visitors per Day'),
				statsLineChart(rep.daily || [], [
					{ key: 'views', label: 'Page views', color: '#1d4ed8' },
					{ key: 'visitors', label: 'Unique visitors', color: '#0f766e' },
					{ key: 'search', label: 'From search engines', color: '#b45309' }
				])
			]));

			body.push(h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:18px;' }, [
				h('h3', null, 'Top Pages'),
				(rep.pages || []).length ? h('div', { className: 'vsa-seo-table-wrap' }, [
					h('table', { className: 'vsa-seo-table' }, [
						h('thead', null, [h('tr', null, [h('th', null, 'Page'), h('th', { style: 'width:120px;' }, 'Views'), h('th', { style: 'width:90px;' }, 'Share')])]),
						h('tbody', null, rep.pages.map(function (p) {
							const share = s.views ? Math.round((p.hits / s.views) * 1000) / 10 : 0;
							return h('tr', null, [
								h('td', null, [
									h('a', { href: site + p.item, target: '_blank', rel: 'noopener noreferrer' }, p.title || decodePath(p.item)),
									p.title ? h('div', { className: 'vsa-seo-help' }, decodePath(p.item)) : null
								]),
								h('td', null, fmtNum(p.hits)),
								h('td', null, share + '%')
							]);
						}))
					])
				]) : h('p', { className: 'vsa-seo-help' }, 'No page views yet in this period. Visits are counted from the moment the module is switched on.')
			]));

			body.push(h('div', { className: 'vsa-seo-stats-grid' }, [
				statsBars('Traffic Sources', rep.channels || []),
				statsBars('Search Engines', rep.engines || [], null, 'No visits from search engines in this period yet.'),
				statsBars('Referring Websites', rep.referrers || [], null, 'No visits from other websites in this period yet.'),
				statsBars('Entry Pages', rep.landing || [], function (r) { return decodePath(r.item); }),
				statsBars('Devices', rep.devices || []),
				statsBars('Browsers', rep.browsers || []),
				statsBars('Operating Systems', rep.os || []),
				statsBars('Countries', rep.countries || [], function (r) {
					try { return regionNames ? (regionNames.of(r.item) || r.item) : r.item; } catch (e) { return r.item; }
				}, 'Country data appears when your host or CDN (for example Cloudflare) passes the visitor country to WordPress.')
			]));

			body.push(h('div', { className: 'vsa-seo-section-card', style: 'margin:18px 0;' }, [
				h('h3', null, '404 Errors per Day'),
				statsLineChart(rep.daily || [], [{ key: 'notfound', label: '404 pages seen by visitors', color: '#b91c1c' }]),
				(rep.notfound || []).length ? h('div', { style: 'margin-top:14px;' }, [
					statsBars('Most Requested Missing Pages', rep.notfound, function (r) { return decodePath(r.item); }),
					h('p', { className: 'vsa-seo-help' }, 'Fix these in the 404 Monitor or Redirections tab.')
				]) : null
			]));
		}

		return h('section', { className: 'vsa-seo-panel' }, [header].concat(body).concat([settingsCard]));
	}


	async function loadAuditData() {
		const ui = state.auditUi;
		if (ui.loading) { return; }
		ui.loading = true;
		render();
		try {
			ui.summary = await apiGet('audit/summary');
			ui.issues = await apiGet('audit/issues?page=' + ui.issuesPage);
			ui.error = '';
		} catch (err) {
			ui.error = err.message || cfg.i18n.error;
		}
		ui.loading = false;
		ui.loaded = true;
		render();
	}

	async function startAudit(mode) {
		const ui = state.auditUi;
		if (ui.running) { return; }
		ui.running = true;
		ui.stop = false;
		ui.done = 0;
		ui.mode = mode;
		ui.log = [];
		ui.failed = [];
		ui.error = '';
		render();
		try {
			await window.VsaSeoAudit.run({ restUrl: cfg.restUrl, nonce: cfg.nonce }, {
				mode: mode,
				shouldStop: function () { return ui.stop; },
				onItem: function (item, saved) {
					ui.done++;
					ui.log.unshift({ title: item.title || '(no title)', score: saved ? saved.score : 0, missing: saved ? saved.missingAlt : 0 });
					ui.log = ui.log.slice(0, 8);
					if (ui.done % 5 === 0) { render(); }
				},
				onFail: function (info) {
					ui.failed.push(info);
					render();
				}
			});
		} catch (err) {
			ui.error = err.message || cfg.i18n.error;
		}
		ui.running = false;
		ui.loaded = false;
		ui.loading = false;
		await loadAuditData();
		showNotice('Audit finished: ' + ui.done + ' item(s) checked.', false);
	}

	async function auditFix(ids, dryRun) {
		const ui = state.auditUi;
		if (ui.busy || !ids.length) { return; }
		ui.busy = true;
		render();
		try {
			const res = await apiPost('audit/fix', { ids: ids, dry_run: dryRun });
			if (dryRun) {
				ui.preview = res.results || [];
			} else {
				ui.preview = null;
				const n = (res.results || []).reduce(function (t, r) { return t + (r.alt ? r.alt.length : 0) + (r.description ? 1 : 0); }, 0);
				showNotice(n + ' change(s) applied. You can undo each post from the list.', false);
				ui.loading = false;
				await loadAuditData();
			}
		} catch (err) {
			showNotice(err.message || cfg.i18n.error, true);
		}
		ui.busy = false;
		render();
	}

	async function auditUndo(id) {
		const ui = state.auditUi;
		if (ui.busy) { return; }
		ui.busy = true;
		render();
		try {
			await apiPost('audit/undo', { id: id });
			showNotice('Changes undone for that post.', false);
			ui.loading = false;
			await loadAuditData();
		} catch (err) {
			showNotice(err.message || cfg.i18n.error, true);
		}
		ui.busy = false;
		render();
	}

	function renderAuditTab() {
		const ui = state.auditUi;
		const enabled = Boolean(state.modules.auto_audit);
		const a = state.audit;
		if (enabled && !ui.loaded && !ui.loading && !ui.running) {
			loadAuditData();
		}
		const header = h('div', { className: 'vsa-seo-panel-header' }, [
			h('div', null, [
				h('h2', null, 'Auto SEO Audit'),
				h('p', { className: 'vsa-seo-panel-desc' }, 'Scores every post and page with the same checks as the editor, and finds images without alt text. Scoring only reads your content. Nothing is edited unless you allow it below.')
			])
		]);

		const typeBoxes = (cfg.postTypes || []).map(function (pt) {
			return h('label', { style: 'font-weight:400;display:inline-flex;align-items:center;gap:6px;margin-right:14px;' }, [
				h('input', {
					type: 'checkbox', checked: (a.post_types || []).indexOf(pt) !== -1,
					onChange: function (e) {
						const set = (a.post_types || []).filter(function (x) { return x !== pt; });
						if (e.target.checked) { set.push(pt); }
						a.post_types = set;
						updateSaveButtonState('audit');
					}
				}),
				pt
			]);
		});

		const settingsCard = h('div', { className: 'vsa-seo-section-card', style: 'margin-top:18px;' }, [
			h('h3', null, 'Audit Settings'),
			h('div', { className: 'vsa-seo-field' }, [
				h('label', null, 'Module'),
				h('div', null, [
					h('label', { style: 'font-weight:400;display:flex;align-items:center;gap:8px;' }, [
						h('input', {
							type: 'checkbox', checked: enabled,
							onChange: function (e) {
								state.modules.auto_audit = e.target.checked;
								ui.loaded = false;
								saveSection('modules');
							}
						}),
						enabled ? 'Auto SEO Audit is ON' : 'Auto SEO Audit is OFF (tick to switch on)'
					])
				])
			]),
			h('div', { className: 'vsa-seo-field' }, [h('label', null, 'Check These Content Types'), h('div', null, typeBoxes)]),
			checkboxField('audit', 'include_drafts', 'Include Drafts', 'Also audit drafts, pending and scheduled items, not only published ones.'),
			checkboxField('audit', 'auto_run', 'Score Automatically', 'Fills in "N/A" scores in the background when you open the Posts or Pages list, and when you open a post or page in the editor. Only the score is stored: your content is never edited.'),
			checkboxField('audit', 'allow_alt_fix', 'Allow Alt Text Fixes', 'OFF by default. When ticked, you can add missing alt text to featured and embedded images. Each change is previewed first and can be undone.'),
			checkboxField('audit', 'allow_desc_fix', 'Allow Meta Description Fixes', 'OFF by default. When ticked, you can fill an EMPTY meta description from the excerpt or opening text. Existing descriptions are never changed.'),
			buildActionBar('audit', function () { saveSection('audit'); })
		]);

		if (!enabled) {
			return h('section', { className: 'vsa-seo-panel' }, [
				header,
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Check all your posts and pages at once'),
					h('p', null, 'Switch on the audit to fill in the "N/A" scores in your Posts list and to list images that are missing alt text. Fixing anything is a separate, optional step that you control.'),
					h('button', { type: 'button', className: 'button button-primary', onClick: function () { state.modules.auto_audit = true; ui.loaded = false; saveSection('modules'); } }, 'Switch on Auto SEO Audit')
				]),
				settingsCard
			]);
		}

		const sm = ui.summary;
		const body = [];
		if (ui.error) {
			body.push(h('div', { className: 'notice notice-warning inline' }, [h('p', null, ui.error)]));
		}
		if (sm) {
			body.push(h('div', { className: 'vsa-seo-stats-cards' }, [
				statsCard('Posts and Pages', sm.total, null, '#1d4ed8', 'Included in the audit'),
				statsCard('With a Score', sm.scored, null, '#15803d', 'Already scored'),
				statsCard('Showing N/A', sm.unscored, null, '#b45309', 'Not scored yet'),
				statsCard('With Missing Alt Text', sm.alt_posts, null, '#b91c1c', 'Found by the last audit')
			]));
		}

		const pct = sm && sm.total ? Math.min(100, Math.round((ui.done / (ui.mode === 'all' ? sm.total : Math.max(1, sm.unscored + ui.done))) * 100)) : 0;
		body.push(h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:18px;' }, [
			h('h3', null, 'Run the Audit'),
			h('p', { className: 'vsa-seo-help' }, 'Keep this page open while it runs. Posts are checked a few at a time, so your site stays fast. You can stop at any time and continue later.'),
			h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;margin:10px 0;' }, [
				h('button', { type: 'button', className: 'button button-primary', disabled: ui.running, onClick: function () { startAudit('unscored'); } }, 'Audit posts showing N/A' + (sm ? ' (' + sm.unscored + ')' : '')),
				h('button', { type: 'button', className: 'button button-secondary', disabled: ui.running, onClick: function () { startAudit('all'); } }, 'Re-score everything'),
				ui.running ? h('button', { type: 'button', className: 'button', onClick: function () { ui.stop = true; render(); } }, ui.stop ? 'Stopping...' : 'Stop') : null
			]),
			ui.running ? h('div', null, [
				h('div', { className: 'vsa-seo-audit-bar' }, [h('div', { className: 'vsa-seo-audit-bar-fill', style: 'width:' + pct + '%' })]),
				h('p', { className: 'vsa-seo-help' }, ui.done + ' checked so far...')
			]) : null,
			ui.log.length ? h('ul', { className: 'vsa-seo-audit-log' }, ui.log.map(function (l) {
				return h('li', null, l.title + ' \u2014 ' + (l.score ? l.score + ' / 100' : 'no score (empty)') + (l.missing ? ' \u00B7 ' + l.missing + ' image(s) without alt text' : ''));
			})) : null,
			ui.failed.length ? h('div', { className: 'notice notice-warning inline', style: 'margin:10px 0;' }, [
				h('p', null, ui.failed.length + ' item(s) could not be scored and were skipped. Open them in the editor: the score is filled in when the post is opened.'),
				h('ul', { className: 'vsa-seo-audit-log' }, ui.failed.map(function (f) {
					return h('li', null, [h('a', { href: f.editLink, target: '_blank', rel: 'noopener noreferrer' }, f.title || ('Post #' + f.id)), ' \u2014 ' + f.reason]);
				}))
			]) : null,
			h('p', { className: 'vsa-seo-help' }, 'Posts with no focus keyword score low because that check fails. Use Import & Export to bring over keywords from your previous SEO plugin, or set one in the editor.')
		]));

		const canFix = Boolean(state.audit.allow_alt_fix || state.audit.allow_desc_fix);
		const iss = ui.issues;
		if (iss) {
			const ids = iss.items.map(function (r) { return r.id; });
			body.push(h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:18px;' }, [
				h('h3', null, 'Images Without Alt Text'),
				iss.items.length ? null : h('p', { className: 'vsa-seo-help' }, 'No problems found yet. Run the audit to check your images.'),
				iss.items.length ? h('div', { className: 'vsa-seo-table-wrap' }, [
					h('table', { className: 'vsa-seo-table' }, [
						h('thead', null, [h('tr', null, [h('th', null, 'Post / Page'), h('th', { style: 'width:150px;' }, 'Missing'), h('th', { style: 'width:220px;' }, 'Action')])]),
						h('tbody', null, iss.items.map(function (r) {
							return h('tr', null, [
								h('td', null, [h('a', { href: r.editLink, target: '_blank', rel: 'noopener noreferrer' }, r.title || '(no title)'), h('div', { className: 'vsa-seo-help' }, r.type + ' \u00B7 ' + r.status)]),
								h('td', null, (r.missing ? r.missing + ' in content' : '') + (r.missing && r.featuredMissing ? ', ' : '') + (r.featuredMissing ? 'featured image' : '')),
								h('td', null, [
									h('button', { type: 'button', className: 'button button-small', disabled: ui.busy || !state.audit.allow_alt_fix, onClick: function () { auditFix([r.id], true); } }, 'Preview'),
									' ',
									h('button', { type: 'button', className: 'button button-small button-primary', disabled: ui.busy || !state.audit.allow_alt_fix, onClick: function () { auditFix([r.id], false); } }, 'Fix'),
									r.canUndo ? h('button', { type: 'button', className: 'button button-small', style: 'margin-left:4px;', disabled: ui.busy, onClick: function () { auditUndo(r.id); } }, 'Undo') : null
								])
							]);
						}))
					])
				]) : null,
				iss.items.length ? h('div', { style: 'margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;' }, [
					h('button', { type: 'button', className: 'button button-secondary', disabled: ui.busy || !canFix, onClick: function () { auditFix(ids, true); } }, 'Preview all on this page'),
					h('button', { type: 'button', className: 'button button-primary', disabled: ui.busy || !canFix, onClick: function () { auditFix(ids, false); } }, 'Fix all on this page'),
					iss.pages > 1 ? h('span', { className: 'vsa-seo-help' }, 'Page ' + iss.page + ' of ' + iss.pages) : null,
					iss.page > 1 ? h('button', { type: 'button', className: 'button', onClick: function () { ui.issuesPage = iss.page - 1; ui.loaded = false; loadAuditData(); } }, 'Previous') : null,
					iss.page < iss.pages ? h('button', { type: 'button', className: 'button', onClick: function () { ui.issuesPage = iss.page + 1; ui.loaded = false; loadAuditData(); } }, 'Next') : null
				]) : null,
				!state.audit.allow_alt_fix && iss.items.length ? h('p', { className: 'vsa-seo-help' }, 'To fix alt text, tick "Allow Alt Text Fixes" below and save. Until then this list is read-only.') : null
			]));
		}

		if (ui.preview) {
			body.push(h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:18px;' }, [
				h('h3', null, 'Preview of Changes (nothing saved yet)'),
				ui.preview.length ? h('div', null, ui.preview.map(function (r) {
					const lines = (r.alt || []).map(function (c) { return (c.where === 'featured' ? 'Featured image' : 'Image in content') + ': alt = "' + c.alt + '"'; });
					if (r.description) { lines.push('Meta description: "' + r.description + '"'); }
					return h('div', { style: 'margin-bottom:10px;' }, [h('strong', null, r.title || '(no title)'), lines.length ? h('ul', { className: 'vsa-seo-audit-log' }, lines.map(function (l) { return h('li', null, l); })) : h('p', { className: 'vsa-seo-help' }, 'Nothing to change.')]);
				})) : h('p', { className: 'vsa-seo-help' }, 'Nothing to change.'),
				h('div', { style: 'display:flex;gap:8px;' }, [
					h('button', { type: 'button', className: 'button button-primary', disabled: ui.busy, onClick: function () { auditFix(ui.preview.map(function (r) { return r.id; }), false); } }, 'Apply these changes'),
					h('button', { type: 'button', className: 'button', onClick: function () { ui.preview = null; render(); } }, 'Cancel')
				])
			]));
		}

		return h('section', { className: 'vsa-seo-panel' }, [header].concat(body).concat([settingsCard]));
	}

	function renderRelatedTab() {
		const r = state.related;
		const enabled = Boolean(state.modules.related_posts);
		const types = Array.isArray(r.post_types) ? r.post_types : ['post'];
		const matchOpts = [
			['both', 'Categories and tags (best match first)'],
			['category', 'Same category only'],
			['tag', 'Same tags only']
		];

		function numberRow(key, label, min, max, help) {
			const id = 'vsa-rel-' + key;
			return h('div', { className: 'vsa-seo-field' }, [
				h('label', { for: id }, label),
				h('div', null, [
					h('input', {
						id: id, type: 'number', min: String(min), max: String(max), value: String(r[key] || ''),
						onInput: function (e) { r[key] = Number(e.target.value); updateSaveButtonState('related'); }
					}),
					help ? h('p', { className: 'vsa-seo-help' }, help) : null
				])
			]);
		}

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Related Posts'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Show attractive cards below each post, matched only by shared categories and/or tags. Turn off any related-posts option in your theme first.')
				])
			]),
			h('div', { className: 'vsa-seo-form-grid' }, [
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Status & Matching'),
					h('div', { className: 'vsa-seo-field' }, [
						h('label', null, 'Module'),
						h('div', null, [
							h('label', { style: 'font-weight:400; display:flex; align-items:center; gap:8px;' }, [
								h('input', {
									type: 'checkbox', checked: enabled,
									onChange: function (e) {
										state.modules.related_posts = e.target.checked;
										saveSection('modules');
									}
								}),
								enabled ? 'Related Posts is ON' : 'Related Posts is OFF (tick to switch on)'
							])
						])
					]),
					h('div', { className: 'vsa-seo-field' }, [
						h('label', { for: 'vsa-rel-match' }, 'Match posts by'),
						h('div', null, [
							h('select', {
								id: 'vsa-rel-match',
								onChange: function (e) { r.match_by = e.target.value; updateSaveButtonState('related'); }
							}, matchOpts.map(function (o) {
								return h('option', { value: o[0], selected: r.match_by === o[0] }, o[1]);
							}))
						])
					]),
					checkboxField('related', 'auto_insert', 'Show Automatically', 'Add the cards below the post content (otherwise use the [vsa_seo_related_posts] shortcode).'),
					h('div', { className: 'vsa-seo-field' }, [
						h('label', null, 'Show on'),
						h('div', null, (cfg.postTypes || ['post', 'page']).map(function (pt) {
							return h('label', { style: 'font-weight:400; display:inline-flex; align-items:center; gap:6px; margin-right:16px;' }, [
								h('input', {
									type: 'checkbox', checked: types.indexOf(pt) !== -1,
									onChange: function (e) {
										const set = (Array.isArray(r.post_types) ? r.post_types : ['post']).filter(function (x) { return x !== pt; });
										if (e.target.checked) { set.push(pt); }
										r.post_types = set;
										updateSaveButtonState('related');
									}
								}),
								pt
							]);
						}))
					])
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Card Layout'),
					textField('related', 'heading', 'Section Heading', 'Leave empty to hide the heading.'),
					numberRow('limit', 'Number of Posts', 1, 12),
					numberRow('columns', 'Columns (desktop)', 1, 4, 'Tablets show 2 columns and phones show 1.'),
					numberRow('excerpt_words', 'Excerpt Length (words)', 10, 120),
					textField('related', 'button_label', 'Button Label'),
					checkboxField('related', 'show_image', 'Featured Image', 'Show the post image at the top of each card.')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Smart 404 Page'),
					h('p', { className: 'vsa-seo-help' }, 'When a visitor opens a link that does not exist, show posts that match the words in that link as cards, filled up with your latest posts. Your theme\'s own 404 message stays. Needs the Related Posts module ON.'),
					checkboxField('related', 'smart_404', 'Suggest Posts on 404', 'Show matching posts as cards on the "Page not found" page.'),
					textField('related', 'heading_404', 'Heading', 'Leave empty to hide the heading.'),
					numberRow('limit_404', 'Number of Posts', 1, 12),
					checkboxField('related', 'search_404', 'Search Box', 'Add a search box above the cards when your theme\'s 404 page has none.')
				])
			]),
			buildActionBar('related', function () { saveSection('related'); })
		]);
	}

	function renderSitemapsTab() {
		const keyTxt = (cfg.homeUrl || window.location.origin + '/') + state.indexnowKey + '.txt';
		const keyLoc = state.indexnowBlockedKey === state.indexnowKey
			? cfg.homeUrl + '?vsa_seo_indexnow_key=' + state.indexnowKey
			: keyTxt;
		if (state.indexnowKey && state.indexnowCheckedKey !== state.indexnowKey) {
			// Some hosts answer missing .txt files themselves, so link to the address that works.
			const checkedKey = state.indexnowKey;
			state.indexnowCheckedKey = checkedKey;
			fetch(keyTxt, { credentials: 'omit', cache: 'no-store' })
				.then(function (res) { return res.text(); })
				.catch(function () { return ''; })
				.then(function (text) {
					if (text.trim() !== checkedKey) {
						state.indexnowBlockedKey = checkedKey;
						render();
					}
				});
		}
		const logRows = state.indexnowLog.length
			? state.indexnowLog.map(function (entry) {
				return h('tr', null, [
					h('td', null, entry.time || ''),
					h('td', null, String(entry.count || 0)),
					h('td', null, entry.first || ''),
					h('td', null, String(entry.status || 0)),
					h('td', null, entry.message || '')
				]);
			})
			: [h('tr', null, [h('td', { colSpan: 5 }, 'No IndexNow submissions recorded yet.')])];

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'XML Sitemaps & Instant Indexing (IndexNow)'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Inspect your styled XML sitemaps, flush sitemap cache, or submit URLs directly to IndexNow.')
				])
			]),
			h('div', { className: 'vsa-seo-form-grid' }, [
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Active XML Sitemap Endpoints'),
					h('p', { className: 'vsa-seo-help', style: 'margin-bottom:12px;' }, 'WordPress core wp-sitemap.xml is automatically replaced when the XML Sitemaps module is enabled.'),
					h('ul', { className: 'vsa-seo-credits-list' }, [
						h('li', null, [h('strong', null, 'Sitemap Index: '), h('a', { href: cfg.sitemapIndex, target: '_blank', rel: 'noopener noreferrer' }, cfg.sitemapIndex)]),
						h('li', null, [h('strong', null, 'Google News Sitemap: '), h('a', { href: cfg.newsSitemap, target: '_blank', rel: 'noopener noreferrer' }, cfg.newsSitemap)]),
						h('li', null, [h('strong', null, 'Video Sitemap: '), h('a', { href: cfg.videoSitemap, target: '_blank', rel: 'noopener noreferrer' }, cfg.videoSitemap)])
					]),
					h('div', { style: 'margin-top:14px;' }, [
						h('button', {
							type: 'button',
							className: 'button button-secondary',
							disabled: state.isSaving,
							onClick: async function () {
								state.isSaving = true;
								render();
								try {
									const res = await apiPost('sitemap/flush', {});
									showNotice((res && res.message) || 'Sitemap cache cleared.', false);
								} catch (err) {
									showNotice(err.message || cfg.i18n.error, true);
								} finally {
									state.isSaving = false;
									render();
								}
							}
						}, 'Clear Sitemap Cache & Flush Rewrites')
					])
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Instant Indexing via IndexNow (Opt-In)'),
					h('div', { className: 'vsa-seo-field' }, [
						h('label', null, 'IndexNow API Key'),
						h('div', null, [
							h('div', { className: 'vsa-seo-media-row' }, [
								h('input', { type: 'text', value: state.indexnowKey, readOnly: true }),
								h('button', {
									type: 'button',
									className: 'button button-secondary',
									disabled: state.isSaving,
									onClick: async function () {
										state.isSaving = true;
										render();
										try {
											const res = await apiPost('indexnow/regenerate', {});
											if (res && res.key) {
												state.indexnowKey = res.key;
											}
											showNotice((res && res.message) || 'Key regenerated.', false);
										} catch (err) {
											showNotice(err.message || cfg.i18n.error, true);
										} finally {
											state.isSaving = false;
											render();
										}
									}
								}, 'Regenerate Key')
							]),
							h('p', { className: 'vsa-seo-help' }, [
								'Verification file is served automatically at: ',
								h('a', { href: keyLoc, target: '_blank', rel: 'noopener noreferrer' }, keyLoc)
							])
						])
					]),
					h('div', { className: 'vsa-seo-field' }, [
						h('label', { for: 'vsa-indexnow-urls' }, 'Submit URLs (one per line, max 50)'),
						h('div', null, [
							h('textarea', {
								id: 'vsa-indexnow-urls',
								rows: 4,
								placeholder: window.location.origin + '/sample-post/',
								onInput: function (e) { state.indexnowUrls = e.target.value; }
							}, state.indexnowUrls),
							h('div', { style: 'margin-top:8px;' }, [
								h('button', {
									type: 'button',
									className: 'button button-primary',
									disabled: state.isSaving,
									onClick: async function () {
										state.isSaving = true;
										render();
										try {
											const res = await apiPost('indexnow/submit', { urls: state.indexnowUrls });
											if (res && Array.isArray(res.log)) {
												state.indexnowLog = res.log;
											}
											showNotice((res && res.message) || 'Submitted.', !(res && res.success));
										} catch (err) {
											showNotice(err.message || cfg.i18n.error, true);
										} finally {
											state.isSaving = false;
											render();
										}
									}
								}, state.isSaving ? 'Submitting...' : 'Submit URLs to IndexNow')
							])
						])
					]),
					h('div', { className: 'vsa-seo-table-wrap', style: 'margin-top:16px;' }, [
						h('table', { className: 'vsa-seo-table' }, [
							h('thead', null, [
								h('tr', null, [
									h('th', null, 'UTC Time'),
									h('th', null, 'URLs'),
									h('th', null, 'First URL'),
									h('th', null, 'HTTP'),
									h('th', null, 'Result')
								])
							]),
							h('tbody', null, logRows)
						])
					])
				])
			])
		]);
	}

	let importDetectLoading = false;
	async function loadImportDetect() {
		if (importDetectLoading) {
			return;
		}
		importDetectLoading = true;
		try {
			const res = await apiGet('import/detect');
			state.importDetect = res;
			render();
		} catch (err) {
			showNotice(err.message || cfg.i18n.error, true);
		} finally {
			importDetectLoading = false;
		}
	}

	const BACKUP_SECTIONS = ['modules', 'general', 'titles', 'related', 'stats', 'audit'];

	/**
	 * Restores settings from a file made by "Download Settings JSON". Unknown entries are ignored.
	 */
	async function restoreSettings(file) {
		if (!file || state.isSaving) {
			return;
		}
		let data = null;
		try {
			data = JSON.parse(await file.text());
		} catch (e) {
			data = null;
		}
		const found = BACKUP_SECTIONS.filter(function (s) {
			return data && data[s] && typeof data[s] === 'object' && !Array.isArray(data[s]);
		});
		if (!found.length) {
			showNotice('This is not a VSA Smart SEO settings file. Nothing was changed.', true);
			return;
		}
		if (!window.confirm('Restore settings from "' + file.name + '"? Your current settings will be replaced.')) {
			return;
		}
		state.isSaving = true;
		render();
		try {
			for (let i = 0; i < found.length; i++) {
				const section = found[i];
				const clean = {};
				Object.keys(state[section]).forEach(function (key) {
					const val = data[section][key];
					const cur = state[section][key];
					const isScalar = ['string', 'number', 'boolean'].indexOf(typeof val) !== -1;
					if (Array.isArray(cur) ? Array.isArray(val) : isScalar) {
						clean[key] = val;
					}
				});
				const res = await apiPost('settings', { section: section, data: clean });
				state[section] = Object.assign({}, res.data);
				snapshots[section] = JSON.stringify(state[section]);
			}
			showNotice('Settings restored from "' + file.name + '".', false);
		} catch (err) {
			showNotice('The restore stopped before it was complete: ' + (err.message || cfg.i18n.error), true);
		} finally {
			state.isSaving = false;
			render();
		}
	}

	async function runOneClickImport(source, includeSettings, includePosts, includeRedirects) {
		state.importStatus = { running: true, progress: 5, message: 'Starting ' + (source === 'rank_math' ? 'Rank Math' : 'Yoast SEO') + ' import...' };
		render();

		try {
			let importedPosts = 0;
			let importedRedirects = 0;

			if (includeSettings) {
				state.importStatus.message = 'Importing global title & meta templates...';
				state.importStatus.progress = 15;
				render();
				await apiPost('import/batch', { source: source, step: 'settings' });
			}

			if (includePosts) {
				let offset = 0;
				let done = false;
				while (!done) {
					const batch = await apiPost('import/batch', { source: source, step: 'posts', offset: offset, batch_size: 50 });
					importedPosts += Number(batch.imported || 0);
					const total = Math.max(1, Number(batch.total || 1));
					offset = Number(batch.next_offset || 0);
					done = Boolean(batch.done);
					state.importStatus.progress = Math.min(85, 20 + Math.round((offset / total) * 65));
					state.importStatus.message = 'Imported ' + importedPosts + ' of ' + total + ' posts...';
					render();
				}
			}

			if (includeRedirects && source === 'rank_math') {
				state.importStatus.message = 'Importing redirections...';
				state.importStatus.progress = 92;
				render();
				const redRes = await apiPost('import/batch', { source: source, step: 'redirects' });
				importedRedirects = Number(redRes.imported || 0);
			}

			state.importStatus = {
				running: false,
				progress: 100,
				message: 'Completed! Imported ' + importedPosts + ' post(s) and ' + importedRedirects + ' redirect(s).'
			};
			showNotice(state.importStatus.message, false);
		} catch (err) {
			state.importStatus = { running: false, progress: 0, message: '' };
			showNotice(err.message || cfg.i18n.error, true);
		} finally {
			render();
		}
	}

	function renderWizardTab() {
		const steps = [
			'1. Site Identity',
			'2. Import SEO Data',
			'3. Sitemaps & IndexNow',
			'4. SEO & Hosting Tweaks',
			'5. Ready!'
		];

		if (!state.importDetect) {
			loadImportDetect();
		}

		const stepper = h('div', { className: 'vsa-seo-filter-pills', style: 'margin-bottom:18px;' }, steps.map(function (lbl, idx) {
			const num = idx + 1;
			return h('button', {
				type: 'button',
				className: 'vsa-seo-pill' + (state.wizardStep === num ? ' is-active' : ''),
				onClick: function () { state.wizardStep = num; render(); }
			}, lbl);
		}));

		let stepContent;
		if (state.wizardStep === 1) {
			stepContent = h('div', { className: 'vsa-seo-section-card' }, [
				h('h3', null, 'Step 1: Site Identity & Schema Graph'),
				h('div', { className: 'vsa-seo-field' }, [
					h('label', null, 'Site Represents'),
					h('select', {
						onChange: function (e) { state.general.site_type = e.target.value; render(); }
					}, [
						h('option', { value: 'organization', selected: state.general.site_type === 'organization' }, 'Organization / Academy / Business'),
						h('option', { value: 'person', selected: state.general.site_type === 'person' }, 'Person / Personal Blog')
					])
				]),
				state.general.site_type === 'organization'
					? textField('general', 'organization_name', 'Organization Name')
					: textField('general', 'person_name', 'Person Name'),
				mediaField('general', 'organization_logo', 'Site Logo URL', 'Used in Organization JSON-LD Schema.')
			]);
		} else if (state.wizardStep === 2) {
			const rm = state.importDetect && state.importDetect.rank_math;
			const yo = state.importDetect && state.importDetect.yoast;
			stepContent = h('div', { className: 'vsa-seo-section-card' }, [
				h('h3', null, 'Step 2: One-Click SEO Data Import (Optional)'),
				h('p', { className: 'vsa-seo-help', style: 'margin-bottom:12px;' }, 'Safely import existing titles, meta descriptions, focus keywords, canonicals, and redirects in batches.'),
				rm && rm.available ? h('div', { style: 'margin-bottom:12px;padding:12px;background:#fff;border:1px solid #bfdbfe;border-radius:8px;' }, [
					h('strong', null, 'Rank Math SEO Detected: '),
					rm.posts + ' posts, ' + rm.redirects + ' redirects ',
					h('button', {
						type: 'button',
						className: 'button button-primary',
						style: 'margin-left:10px;',
						disabled: state.importStatus.running,
						onClick: function () { runOneClickImport('rank_math', true, true, true); }
					}, 'Import from Rank Math')
				]) : null,
				yo && yo.available ? h('div', { style: 'margin-bottom:12px;padding:12px;background:#fff;border:1px solid #bfdbfe;border-radius:8px;' }, [
					h('strong', null, 'Yoast SEO Detected: '),
					yo.posts + ' posts ',
					h('button', {
						type: 'button',
						className: 'button button-primary',
						style: 'margin-left:10px;',
						disabled: state.importStatus.running,
						onClick: function () { runOneClickImport('yoast', true, true, false); }
					}, 'Import from Yoast SEO')
				]) : null,
				(!rm || !rm.available) && (!yo || !yo.available) ? h('p', null, 'No Rank Math or Yoast SEO data found. You can skip this step.') : null,
				state.importStatus.message ? h('p', { style: 'font-weight:600;color:#15803d;' }, state.importStatus.message) : null
			]);
		} else if (state.wizardStep === 3) {
			stepContent = h('div', { className: 'vsa-seo-section-card' }, [
				h('h3', null, 'Step 3: XML Sitemaps & IndexNow'),
				checkboxField('modules', 'sitemap', 'XML Sitemaps', 'Generate XSL-styled XML sitemaps for posts, pages, CPTs, taxonomies, images, news, and video.'),
				checkboxField('general', 'sitemap_include_images', 'Include Images in Sitemaps', 'Attach featured and content images inside XML sitemaps.'),
				checkboxField('modules', 'instant_indexing', 'Instant Indexing (IndexNow)', 'Enable IndexNow key routing & manual/automatic URL submission (opt-in).'),
				checkboxField('general', 'indexnow_auto_ping', 'Auto-Ping on Publish', 'Automatically submit new/updated posts to IndexNow.')
			]);
		} else if (state.wizardStep === 4) {
			stepContent = h('div', { className: 'vsa-seo-section-card' }, [
				h('h3', null, 'Step 4: Beginner-Friendly SEO & Shared Hosting Defaults'),
				checkboxField('titles', 'tag_noindex', 'Noindex Tag Archives', 'Recommended to avoid thin duplicate tag archive pages.'),
				checkboxField('titles', 'author_noindex', 'Noindex Author Archives', 'Recommended for single-author sites.'),
				checkboxField('general', 'image_auto_alt', 'Auto Image Alt Fallback', 'Automatically add missing alt tags using post title.'),
				checkboxField('general', 'redirect_auto_post_slug', 'Auto-Redirect on Slug Change', 'Create 301 redirects automatically when post slugs change.'),
				checkboxField('general', 'monitor_404_ignore_assets', 'Ignore Static Assets in 404 Log', 'Skip missing .jpg/.css/.js requests to keep shared-hosting DBs lean.')
			]);
		} else {
			stepContent = h('div', { className: 'vsa-seo-section-card' }, [
				h('h3', null, 'Step 5: Your Site Is Ready!'),
				h('p', null, 'VSA Smart SEO Suite is configured with 100% free features and zero upsells. Click Finish Setup to save your choices and return to the Dashboard.'),
				h('button', {
					type: 'button',
					className: 'button button-primary button-large',
					disabled: state.isSaving,
					onClick: async function () {
						state.isSaving = true;
						render();
						try {
							await apiPost('settings', { section: 'modules', data: state.modules });
							await apiPost('settings', { section: 'general', data: state.general });
							await apiPost('settings', { section: 'titles', data: state.titles });
							const res = await apiPost('wizard/complete', {});
							snapshots.modules = JSON.stringify(state.modules);
							snapshots.general = JSON.stringify(state.general);
							snapshots.titles = JSON.stringify(state.titles);
							state.activeTab = 'dashboard';
							showNotice((res && res.message) || 'Setup completed!', false);
						} catch (err) {
							showNotice(err.message || cfg.i18n.error, true);
						} finally {
							state.isSaving = false;
							render();
						}
					}
				}, state.isSaving ? 'Saving...' : 'Save & Finish Setup')
			]);
		}

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Setup Wizard'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Configure VSA Smart SEO Suite in 5 quick steps.')
				])
			]),
			stepper,
			stepContent,
			h('div', { className: 'vsa-seo-actions-bar' }, [
				state.wizardStep > 1 ? h('button', {
					type: 'button',
					className: 'button button-secondary',
					onClick: function () { state.wizardStep--; render(); }
				}, '← Back') : null,
				state.wizardStep < 5 ? h('button', {
					type: 'button',
					className: 'button button-primary',
					onClick: function () { state.wizardStep++; render(); }
				}, 'Next Step →') : null
			])
		]);
	}

	function renderImportTab() {
		if (!state.importDetect) {
			loadImportDetect();
		}

		const rm = state.importDetect && state.importDetect.rank_math;
		const yo = state.importDetect && state.importDetect.yoast;

		if (!state.importDetect) {
			return h('section', { className: 'vsa-seo-panel' }, [
				h('div', { className: 'vsa-seo-panel-header' }, [
					h('div', null, [
						h('h2', null, 'One-Click SEO Importer & Settings Backup'),
						h('p', { className: 'vsa-seo-panel-desc' }, 'Detecting Rank Math and Yoast SEO data\u2026')
					])
				])
			]);
		}

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'One-Click SEO Importer & Settings Backup'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Migrate SEO titles, descriptions, focus keywords, canonicals, robots, social cards, and redirects in shared-hosting-safe batches.')
				])
			]),
			state.importStatus.running || state.importStatus.progress > 0 ? h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:16px;background:#eff6ff;border-color:#93c5fd;' }, [
				h('strong', null, state.importStatus.message),
				h('div', { className: 'vsa-seo-meter', style: 'height:10px;margin-top:8px;' }, [
					h('div', { className: 'vsa-seo-meter-fill is-good', style: 'width:' + state.importStatus.progress + '%' })
				])
			]) : null,
			h('div', { className: 'vsa-seo-form-grid' }, [
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Rank Math SEO'),
					rm && rm.available
						? h('div', null, [
							h('p', null, 'Detected ' + rm.posts + ' post(s) and ' + rm.redirects + ' redirect rule(s).'),
							h('button', {
								type: 'button',
								className: 'button button-primary',
								disabled: state.importStatus.running,
								onClick: function () { runOneClickImport('rank_math', true, true, true); }
							}, 'Import All from Rank Math')
						])
						: h('p', { className: 'vsa-seo-help' }, 'No Rank Math SEO data detected on this site.')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Yoast SEO'),
					yo && yo.available
						? h('div', null, [
							h('p', null, 'Detected ' + yo.posts + ' post(s) with Yoast SEO metadata.'),
							h('button', {
								type: 'button',
								className: 'button button-primary',
								disabled: state.importStatus.running,
								onClick: function () { runOneClickImport('yoast', true, true, false); }
							}, 'Import All from Yoast SEO')
						])
						: h('p', { className: 'vsa-seo-help' }, 'No Yoast SEO data detected on this site.')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Back Up and Restore Settings (JSON)'),
					h('p', { className: 'vsa-seo-help', style: 'margin-bottom:10px;' }, 'Download a backup of your modules and settings, or restore one. AI keys, role permissions and redirects are not included.'),
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: function () {
							const backup = {};
							BACKUP_SECTIONS.forEach(function (s) { backup[s] = state[s]; });
							const payload = JSON.stringify(backup, null, 2);
							const blob = new Blob([payload], { type: 'application/json' });
							const a = document.createElement('a');
							a.href = URL.createObjectURL(blob);
							a.download = 'vsa-smart-seo-settings.json';
							a.click();
						}
					}, 'Download Settings JSON'),
					' ',
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						disabled: state.isSaving,
						onClick: function () {
							const input = document.createElement('input');
							input.type = 'file';
							input.accept = '.json,application/json';
							input.addEventListener('change', function () { restoreSettings(input.files[0]); });
							input.click();
						}
					}, 'Restore from File')
				])
			])
		]);
	}

	async function loadRedirects() {
		try {
			const q = 'redirects?page=' + state.redirectsData.page + '&search=' + encodeURIComponent(state.redirectsData.search || '');
			const res = await apiGet(q);
			state.redirectsData = Object.assign(state.redirectsData, res, { loaded: true });
			render();
		} catch (err) {
			showNotice(err.message || cfg.i18n.error, true);
		}
	}

	async function load404Logs() {
		try {
			const q = '404-logs?page=' + state.logs404Data.page + '&orderby=' + encodeURIComponent(state.logs404Data.orderby) + '&search=' + encodeURIComponent(state.logs404Data.search || '');
			const res = await apiGet(q);
			state.logs404Data = Object.assign(state.logs404Data, res, { loaded: true });
			render();
		} catch (err) {
			showNotice(err.message || cfg.i18n.error, true);
		}
	}

	function renderRedirectionsTab() {
		if (!state.redirectsData.loaded) {
			state.redirectsData.loaded = true;
			loadRedirects();
		}

		const rf = state.redirectForm;
		const isGone = Number(rf.status_code) === 410 || Number(rf.status_code) === 451;

		const rows = state.redirectsData.items.length
			? state.redirectsData.items.map(function (r) {
				return h('tr', null, [
					h('td', null, h('code', null, r.source_url)),
					h('td', null, r.match_type),
					h('td', null, r.destination_url || '—'),
					h('td', null, String(r.status_code)),
					h('td', null, String(r.hits || 0)),
					h('td', null, r.status),
					h('td', { className: 'vsa-seo-actions-cell' }, h('div', { className: 'vsa-seo-row-actions' }, [
						h('button', {
							type: 'button',
							className: 'button button-secondary button-small',
							style: 'margin-right:4px;',
							onClick: function () {
								state.redirectForm = {
									id: Number(r.id),
									source_url: r.source_url,
									match_type: r.match_type,
									destination_url: r.destination_url || '',
									status_code: Number(r.status_code),
									status: r.status
								};
								window.scrollTo({ top: 0, behavior: 'smooth' });
								render();
							}
						}, 'Edit'),
						h('button', {
							type: 'button',
							className: 'button button-link-delete button-small',
							onClick: async function () {
								try {
									const res = await apiDelete('redirects/' + r.id);
									showNotice((res && res.message) || 'Deleted.', false);
									loadRedirects();
								} catch (err) {
									showNotice(err.message, true);
								}
							}
						}, 'Delete')
					]))
				]);
			})
			: [h('tr', null, [h('td', { colSpan: 7 }, 'No redirects configured yet.')])];

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Redirection Manager'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Manage 301/302/307/410/451 rules, regex patterns, and CSV import/export.')
				])
			]),
			h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:18px;' }, [
				h('h3', null, rf.id ? 'Edit Redirect #' + rf.id : 'Add New Redirect'),
				h('div', { className: 'vsa-seo-field' }, [
					h('label', null, 'Source URL / Pattern'),
					h('input', {
						type: 'text',
						placeholder: '/old-page',
						value: rf.source_url,
						onInput: function (e) { rf.source_url = e.target.value; }
					})
				]),
				h('div', { className: 'vsa-seo-field' }, [
					h('label', null, 'Match Type'),
					h('select', {
						onChange: function (e) { rf.match_type = e.target.value; }
					}, [
						h('option', { value: 'exact', selected: rf.match_type === 'exact' }, 'Exact Match'),
						h('option', { value: 'prefix', selected: rf.match_type === 'prefix' }, 'Starts With (Prefix, supports $1)'),
						h('option', { value: 'regex', selected: rf.match_type === 'regex' }, 'Regex (supports $1, $2)')
					])
				]),
				h('div', { className: 'vsa-seo-field' }, [
					h('label', null, 'HTTP Status Code'),
					h('select', {
						onChange: function (e) { rf.status_code = Number(e.target.value); render(); }
					}, [
						h('option', { value: '301', selected: Number(rf.status_code) === 301 }, '301 Permanent Move'),
						h('option', { value: '302', selected: Number(rf.status_code) === 302 }, '302 Temporary Move'),
						h('option', { value: '307', selected: Number(rf.status_code) === 307 }, '307 Temporary Redirect'),
						h('option', { value: '410', selected: Number(rf.status_code) === 410 }, '410 Content Deleted (Gone)'),
						h('option', { value: '451', selected: Number(rf.status_code) === 451 }, '451 Unavailable For Legal Reasons')
					])
				]),
				!isGone ? h('div', { className: 'vsa-seo-field' }, [
					h('label', null, 'Destination URL'),
					h('input', {
						type: 'url',
						placeholder: window.location.origin + '/new-page/',
						value: rf.destination_url,
						onInput: function (e) { rf.destination_url = e.target.value; }
					})
				]) : null,
				h('div', { style: 'display:flex;gap:8px;' }, [
					h('button', {
						type: 'button',
						className: 'button button-primary',
						onClick: async function () {
							try {
								const res = await apiPost('redirects', rf);
								state.redirectForm = { id: 0, source_url: '', match_type: 'exact', destination_url: '', status_code: 301, status: 'active' };
								showNotice((res && res.message) || 'Saved.', false);
								loadRedirects();
							} catch (err) {
								showNotice(err.message, true);
							}
						}
					}, rf.id ? 'Update Redirect' : 'Add Redirect'),
					rf.id ? h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: function () {
							state.redirectForm = { id: 0, source_url: '', match_type: 'exact', destination_url: '', status_code: 301, status: 'active' };
							render();
						}
					}, 'Cancel Edit') : null
				])
			]),
			h('div', { className: 'vsa-seo-filter-bar' }, [
				h('input', {
					type: 'search',
					className: 'vsa-seo-search-input',
					placeholder: 'Search redirects...',
					value: state.redirectsData.search,
					onInput: function (e) { state.redirectsData.search = e.target.value; },
					onKeyDown: function (e) { if (e.key === 'Enter') { state.redirectsData.page = 1; loadRedirects(); } }
				}),
				h('div', { style: 'display:flex;gap:8px;' }, [
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: function () { state.redirectsData.page = 1; loadRedirects(); }
					}, 'Search'),
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: async function () {
							try {
								const res = await apiGet('redirects/csv');
								const blob = new Blob([res.csv || ''], { type: 'text/csv;charset=utf-8;' });
								const a = document.createElement('a');
								a.href = URL.createObjectURL(blob);
								a.download = 'vsa-seo-redirects.csv';
								a.click();
							} catch (err) {
								showNotice(err.message, true);
							}
						}
					}, 'Export CSV')
				])
			]),
			h('div', { className: 'vsa-seo-table-wrap' }, [
				h('table', { className: 'vsa-seo-table' }, [
					h('thead', null, [
						h('tr', null, [
							h('th', null, 'Source'),
							h('th', null, 'Match'),
							h('th', null, 'Destination'),
							h('th', null, 'Code'),
							h('th', null, 'Hits'),
							h('th', null, 'Status'),
							h('th', null, 'Actions')
						])
					]),
					h('tbody', null, rows)
				])
			]),
			h('div', { className: 'vsa-seo-section-card', style: 'margin-top:18px;' }, [
				h('h3', null, 'Import Redirects from CSV'),
				h('p', { className: 'vsa-seo-help', style: 'margin-bottom:8px;' }, 'Format: source_url,match_type,destination_url,status_code,status'),
				h('textarea', {
					rows: 4,
					style: 'width:100%;max-width:720px;font-family:monospace;font-size:12px;',
					placeholder: '/old-link,exact,' + window.location.origin + '/new-link/,301,active',
					onInput: function (e) { state.csvImportText = e.target.value; }
				}, state.csvImportText),
				h('div', { style: 'margin-top:8px;' }, [
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: async function () {
							try {
								const res = await apiPost('redirects/csv', { csv: state.csvImportText });
								state.csvImportText = '';
								showNotice((res && res.message) || 'Imported.', false);
								loadRedirects();
							} catch (err) {
								showNotice(err.message, true);
							}
						}
					}, 'Import CSV Rules')
				])
			])
		]);
	}

	function renderMonitor404Tab() {
		if (!state.logs404Data.loaded) {
			state.logs404Data.loaded = true;
			load404Logs();
		}

		const rows = state.logs404Data.items.length
			? state.logs404Data.items.map(function (item) {
				return h('tr', null, [
					h('td', null, h('code', null, item.url)),
					h('td', null, String(item.hits || 1)),
					h('td', null, item.last_seen || ''),
					h('td', null, item.referrer || '—'),
					h('td', { className: 'vsa-seo-actions-cell' }, h('div', { className: 'vsa-seo-row-actions' }, [
						h('button', {
							type: 'button',
							className: 'button button-primary button-small',
							onClick: function () {
								state.quickRedirect = {
									log_404_id: Number(item.id),
									source_url: item.url,
									destination_url: '',
									status_code: 301
								};
								window.scrollTo({ top: 0, behavior: 'smooth' });
								render();
							}
						}, 'Redirect'),
						h('button', {
							type: 'button',
							className: 'button button-link-delete button-small',
							onClick: async function () {
								try {
									await apiDelete('404-logs?id=' + item.id);
									load404Logs();
								} catch (err) {
									showNotice(err.message, true);
								}
							}
						}, 'Delete')
					]))
				]);
			})
			: [h('tr', null, [h('td', { colSpan: 5 }, 'No 404 errors logged yet.')])];

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, '404 Monitor (Aggregated & Auto-Pruned)'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Grouped by unique URL and pruned daily to keep shared-hosting databases fast.')
				]),
				h('button', {
					type: 'button',
					className: 'button button-secondary',
					onClick: async function () {
						if (!window.confirm('Clear all logged 404 entries?')) return;
						try {
							const res = await apiDelete('404-logs');
							showNotice((res && res.message) || 'Cleared.', false);
							load404Logs();
						} catch (err) {
							showNotice(err.message, true);
						}
					}
				}, 'Clear All 404 Logs')
			]),
			state.quickRedirect ? h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:16px;border-color:#93c5fd;background:#eff6ff;' }, [
				h('h3', null, 'Create 1-Click Redirect for ' + state.quickRedirect.source_url),
				h('div', { className: 'vsa-seo-field' }, [
					h('label', null, 'Destination URL'),
					h('input', {
						type: 'url',
						placeholder: window.location.origin + '/target-page/',
						value: state.quickRedirect.destination_url,
						onInput: function (e) { state.quickRedirect.destination_url = e.target.value; }
					})
				]),
				h('div', { style: 'display:flex;gap:8px;' }, [
					h('button', {
						type: 'button',
						className: 'button button-primary',
						onClick: async function () {
							try {
								const res = await apiPost('redirects', {
									source_url: state.quickRedirect.source_url,
									match_type: 'exact',
									destination_url: state.quickRedirect.destination_url,
									status_code: 301,
									status: 'active',
									log_404_id: state.quickRedirect.log_404_id
								});
								state.quickRedirect = null;
								state.redirectsData.loaded = false;
								showNotice((res && res.message) || 'Redirect created.', false);
								load404Logs();
							} catch (err) {
								showNotice(err.message, true);
							}
						}
					}, 'Create 301 Redirect & Remove 404'),
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: function () { state.quickRedirect = null; render(); }
					}, 'Cancel')
				])
			]) : null,
			h('div', { className: 'vsa-seo-filter-bar' }, [
				h('input', {
					type: 'search',
					className: 'vsa-seo-search-input',
					placeholder: 'Filter 404 URLs...',
					value: state.logs404Data.search,
					onInput: function (e) { state.logs404Data.search = e.target.value; },
					onKeyDown: function (e) { if (e.key === 'Enter') { state.logs404Data.page = 1; load404Logs(); } }
				}),
				h('div', { style: 'display:flex;gap:8px;' }, [
					h('select', {
						onChange: function (e) { state.logs404Data.orderby = e.target.value; load404Logs(); }
					}, [
						h('option', { value: 'last_seen', selected: state.logs404Data.orderby === 'last_seen' }, 'Sort by Latest'),
						h('option', { value: 'hits', selected: state.logs404Data.orderby === 'hits' }, 'Sort by Most Hits')
					]),
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: function () { state.logs404Data.page = 1; load404Logs(); }
					}, 'Search')
				])
			]),
			h('div', { className: 'vsa-seo-table-wrap' }, [
				h('table', { className: 'vsa-seo-table' }, [
					h('thead', null, [
						h('tr', null, [
							h('th', null, 'Missing URL'),
							h('th', null, 'Hits'),
							h('th', null, 'Last Seen (UTC)'),
							h('th', null, 'Referrer'),
							h('th', null, 'Actions')
						])
					]),
					h('tbody', null, rows)
				])
			])
		]);
	}

	function renderIntegrationsTab() {
		const aiEnabled = Boolean(state.modules.content_ai);

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Optional BYOK Content AI'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Bring your own API keys. Keys stay strictly on your WordPress server and are never exposed in public pages.')
				])
			]),
			h('div', { className: 'vsa-seo-form-grid' }, [
				h('div', { className: 'vsa-seo-section-card' }, [
					h('div', { style: 'display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px;' }, [
						h('h3', { style: 'margin:0;' }, 'BYOK Content AI (Google Gemini / OpenAI)'),
						!aiEnabled ? h('button', {
							type: 'button',
							className: 'button button-secondary button-small',
							onClick: function () {
								state.modules.content_ai = true;
								saveSection('modules');
							}
						}, 'Enable Content AI Module') : h('span', { className: 'vsa-seo-status-chip is-ready' }, 'Module Enabled')
					]),
					h('div', { className: 'vsa-seo-guide-box' }, [
						h('h4', null, 'Beginner Guide: How to Get Your Free AI API Key'),
						h('ol', null, [
							h('li', null, [h('strong', null, 'Google Gemini (Free Tier Recommended): '), 'Click "Get Free Gemini API Key" below, sign in with Google, click "Create API key", copy it, and paste it into Gemini API Key.']),
							h('li', null, [h('strong', null, 'OpenAI (Optional Alternative): '), 'Click "Get OpenAI API Key", create a secret key, and select OpenAI as your AI Provider.']),
							h('li', null, 'Click "Save Changes", then click "Test Saved AI Key" to verify everything works before editing posts.')
						]),
						h('div', { className: 'vsa-seo-guide-actions' }, [
							h('a', {
								href: 'https://aistudio.google.com/apikey',
								target: '_blank',
								rel: 'noopener noreferrer',
								className: 'button button-primary button-small'
							}, 'Get Free Gemini API Key ↗'),
							h('a', {
								href: 'https://platform.openai.com/api-keys',
								target: '_blank',
								rel: 'noopener noreferrer',
								className: 'button button-secondary button-small'
							}, 'Get OpenAI API Key ↗'),
							h('button', {
								type: 'button',
								className: 'button button-secondary button-small',
								disabled: state.isSaving,
								onClick: async function () {
									try {
										const res = await apiPost('ai/test', {});
										showNotice((res && res.message) || 'AI connection verified!', false);
									} catch (err) {
										showNotice(err.message || cfg.i18n.error, true);
									}
								}
							}, 'Test Saved AI Key')
						])
					]),
					h('div', { className: 'vsa-seo-field' }, [
						h('label', { for: 'vsa-ai-provider' }, 'AI Provider'),
						h('select', {
							id: 'vsa-ai-provider',
							onChange: function (e) {
								state.integrations.ai_provider = e.target.value;
								render();
							}
						}, [
							h('option', { value: 'gemini', selected: state.integrations.ai_provider === 'gemini' }, 'Google Gemini (Free Tier Available)'),
							h('option', { value: 'openai', selected: state.integrations.ai_provider === 'openai' }, 'OpenAI')
						])
					]),
					textField('integrations', 'gemini_api_key', 'Gemini API Key', 'Masked when saved. Clear and enter a new value to replace.', 'password'),
					textField('integrations', 'gemini_model', 'Gemini Model', 'Default: gemini-3.5-flash-lite'),
					textField('integrations', 'openai_api_key', 'OpenAI API Key', 'Masked when saved. Clear and enter a new value to replace.', 'password'),
					textField('integrations', 'openai_model', 'OpenAI Model', 'Default: gpt-4o-mini')
				])
			]),
			buildActionBar('integrations', function () { saveSection('integrations'); })
		]);
	}

	function renderRolesTab() {
		const caps = cfg.capabilities || {};
		const capKeys = Object.keys(caps);
		const roleSlugs = Object.keys(state.roles);

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Role & Capability Manager'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Control which WordPress roles can access each SEO feature. Administrator retains settings access to prevent lockout.')
				])
			]),
			h('div', { className: 'vsa-seo-table-wrap' }, [
				h('table', { className: 'vsa-seo-table vsa-seo-roles-table' }, [
					h('thead', null, [
						h('tr', null, [
							h('th', null, 'Role')
						].concat(capKeys.map(function (capKey) {
							return h('th', { className: 'is-center', title: caps[capKey].description }, caps[capKey].label);
						})))
					]),
					h('tbody', null, roleSlugs.map(function (slug) {
						return h('tr', null, [
							h('td', null, h('strong', null, state.roles[slug].name))
						].concat(capKeys.map(function (capKey) {
							const locked = slug === 'administrator' && capKey === 'vsa_seo_manage_options';
							return h('td', { className: 'is-center' }, [
								h('input', {
									type: 'checkbox',
									'aria-label': state.roles[slug].name + ': ' + caps[capKey].label,
									checked: Boolean(state.roles[slug].caps[capKey]),
									disabled: locked,
									onChange: function (e) {
										state.roles[slug].caps[capKey] = e.target.checked;
										updateSaveButtonState('roles');
									}
								})
							]);
						})));
					}))
				])
			]),
			buildActionBar(
				'roles',
				function () { saveRoles('save'); },
				[
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						disabled: state.isSaving,
						onClick: function () {
							if (window.confirm(cfg.i18n.resetRoles)) {
								saveRoles('reset');
							}
						}
					}, 'Reset Defaults')
				]
			)
		]);
	}

	function renderCreditsTab() {
		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Credits, Philosophy & Support'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Built for the WordPress community with zero subscriptions, zero feature paywalls, and zero upgrade nags.')
				])
			]),
			h('div', { className: 'vsa-seo-credits-card' }, [
				h('img', {
					src: cfg.logoUrl,
					alt: 'Vidyasagar Academy Logo',
					className: 'vsa-seo-credits-logo',
					width: '104',
					height: '104',
					loading: 'lazy',
					decoding: 'async'
				}),
				h('div', null, [
					h('h3', { style: 'margin-top:0;' }, 'VSA Smart SEO Suite'),
					h('p', null, 'An open-source, full-featured SEO suite crafted for educators, bloggers, WooCommerce stores, and agencies running on shared cPanel hosting or cloud VPS servers.'),
					h('ul', { className: 'vsa-seo-credits-list' }, [
						h('li', null, [h('strong', null, 'Developers: '), 'Prof. Dattaraj S. Vidyasagar & Prof. Yash Vidyasagar']),
						h('li', null, [h('strong', null, 'Organization: '), 'Vidyasagar Academy']),
						h('li', null, [
							h('strong', null, 'Website: '),
							h('a', { href: 'https://vsa.edu.in/', target: '_blank', rel: 'noopener noreferrer' }, 'https://vsa.edu.in/')
						]),
						h('li', null, [
							h('strong', null, 'GitHub Repository: '),
							h('a', { href: 'https://github.com/dsvakola/VSA-Smart-SEO-Suite', target: '_blank', rel: 'noopener noreferrer' }, 'https://github.com/dsvakola/VSA-Smart-SEO-Suite')
						]),
						h('li', null, [
							h('strong', null, 'Privacy Policy: '),
							h('a', { href: 'https://github.com/dsvakola/VSA-Smart-SEO-Suite/blob/main/privacy-policy.md', target: '_blank', rel: 'noopener noreferrer' }, 'privacy-policy.md')
						]),
						h('li', null, [
							h('strong', null, 'Support Email: '),
							h('a', { href: 'mailto:softinquiry@vsa.edu.in' }, 'softinquiry@vsa.edu.in')
						]),
						h('li', null, [h('strong', null, 'License: '), 'GNU General Public License v3.0 or later (GPLv3+)'])
					])
				])
			])
		]);
	}

	function syncTabLinks() {
		const tabLinks = document.querySelectorAll('.vsa-seo-tab');
		tabLinks.forEach(function (link) {
			const slug = link.getAttribute('data-tab');
			link.classList.toggle('is-active', slug === state.activeTab);
		});
	}

	function bindTabNavigation() {
		const tabLinks = document.querySelectorAll('.vsa-seo-tab');
		tabLinks.forEach(function (link) {
			link.addEventListener('click', function (e) {
				const slug = link.getAttribute('data-tab');
				if (!slug) {
					return;
				}
				e.preventDefault();
				state.activeTab = slug;
				if (window.history && window.history.pushState) {
					window.history.pushState({ tab: slug }, '', link.href);
				}
				render();
			});
		});

		window.addEventListener('popstate', function () {
			const params = new URLSearchParams(window.location.search);
			state.activeTab = params.get('tab') || 'dashboard';
			render();
		});
	}

	function render() {
		syncTabLinks();
		root.innerHTML = '';

		let view;
		switch (state.activeTab) {
			case 'dashboard':
				view = renderDashboardTab();
				break;
			case 'wizard':
				view = renderWizardTab();
				break;
			case 'general':
				view = renderGeneralTab();
				break;
			case 'titles':
				view = renderTitlesTab();
				break;
			case 'statistics':
				view = renderStatisticsTab();
				break;
			case 'audit':
				view = renderAuditTab();
				break;
			case 'related':
				view = renderRelatedTab();
				break;
			case 'sitemaps':
				view = renderSitemapsTab();
				break;
			case 'redirections':
				view = renderRedirectionsTab();
				break;
			case 'monitor404':
				view = renderMonitor404Tab();
				break;
			case 'integrations':
				view = renderIntegrationsTab();
				break;
			case 'import':
				view = renderImportTab();
				break;
			case 'roles':
				view = renderRolesTab();
				break;
			case 'credits':
				view = renderCreditsTab();
				break;
			default:
				view = renderDashboardTab();
				break;
		}

		root.appendChild(view);
	}

	bindTabNavigation();
	render();
	// Warm the importer detection in the background so the Import tab opens instantly.
	window.setTimeout(function () {
		if (!state.importDetect) {
			loadImportDetect();
		}
	}, 400);
})();
