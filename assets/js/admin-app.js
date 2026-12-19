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
		integrations: Object.assign({}, cfg.integrations || {}),
		roles: cloneRoles(cfg.roles || {}),
		indexnowKey: cfg.indexnowKey || '',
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
		gscReport: { loaded: false, loading: false, data: null, error: '' },
		gscDays: 28,
		gscForceRefresh: false,
		isSaving: false,
		lastFocusedInput: null
	};

	const snapshots = {
		modules: JSON.stringify(state.modules),
		general: JSON.stringify(state.general),
		titles: JSON.stringify(state.titles),
		related: JSON.stringify(state.related),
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

	async function apiGet(endpoint) {
		const res = await fetch(cfg.restUrl + endpoint, {
			headers: { 'X-WP-Nonce': cfg.nonce }
		});
		const json = await res.json();
		if (!res.ok) {
			throw new Error((json && json.message) || cfg.i18n.error);
		}
		return json;
	}

	async function apiDelete(endpoint) {
		const res = await fetch(cfg.restUrl + endpoint, {
			method: 'DELETE',
			headers: { 'X-WP-Nonce': cfg.nonce }
		});
		const json = await res.json();
		if (!res.ok) {
			throw new Error((json && json.message) || cfg.i18n.error);
		}
		return json;
	}

	async function apiPost(endpoint, payload) {
		const res = await fetch(cfg.restUrl + endpoint, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify(payload)
		});
		const json = await res.json();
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
					checkboxField('titles', 'page_noindex', 'Noindex Pages by Default', 'Discourage search engines from indexing Pages globally.')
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
				])
			]),
			buildActionBar('related', function () { saveSection('related'); })
		]);
	}

	function renderSitemapsTab() {
		const keyLoc = window.location.origin + '/' + state.indexnowKey + '.txt';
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

	function svgEl(tag, attrs, children) {
		const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (k) {
				if (attrs[k] !== null && attrs[k] !== undefined) {
					node.setAttribute(k, String(attrs[k]));
				}
			});
		}
		if (Array.isArray(children)) {
			children.forEach(function (c) {
				if (c instanceof Node) node.appendChild(c);
				else if (c !== null && c !== undefined) node.appendChild(document.createTextNode(String(c)));
			});
		}
		return node;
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
					h('h3', null, 'Export VSA Smart SEO Settings (JSON)'),
					h('p', { className: 'vsa-seo-help', style: 'margin-bottom:10px;' }, 'Download a portable backup of your Modules, General Settings, and Titles & Meta templates.'),
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: function () {
							const payload = JSON.stringify({
								modules: state.modules,
								general: state.general,
								titles: state.titles
							}, null, 2);
							const blob = new Blob([payload], { type: 'application/json' });
							const a = document.createElement('a');
							a.href = URL.createObjectURL(blob);
							a.download = 'vsa-smart-seo-settings.json';
							a.click();
						}
					}, 'Download Settings JSON')
				])
			])
		]);
	}

	async function loadGscReport() {
		if (state.gscReport.loading) return;
		state.gscReport.loading = true;
		state.gscReport.error = '';
		render();
		try {
			const res = await apiGet('gsc/report?days=' + state.gscDays + (state.gscForceRefresh ? '&refresh=1' : ''));
			state.gscForceRefresh = false;
			state.gscReport = { loaded: true, loading: false, data: res, error: '' };
		} catch (err) {
			state.gscReport = { loaded: true, loading: false, data: null, error: err.message || cfg.i18n.error };
		}
		render();
	}

	function fmtNum(n) {
		return Number(n || 0).toLocaleString();
	}

	function renderGscSvgChart(daily, metric, color) {
		const w = 720;
		const hgt = 190;
		const padL = 44;
		const padR = 16;
		const padT = 14;
		const padB = 28;
		if (!Array.isArray(daily) || daily.length < 2) {
			return h('p', { className: 'vsa-seo-help' }, 'Not enough daily Search Console data yet to plot a trend.');
		}
		const vals = daily.map(function (d) { return Number(d[metric] || 0); });
		const maxV = Math.max(1, Math.max.apply(null, vals));
		const stepX = (w - padL - padR) / (daily.length - 1);
		const yOf = function (v) { return Math.round(hgt - padB - (v / maxV) * (hgt - padT - padB)); };
		const pts = vals.map(function (v, i) { return Math.round(padL + i * stepX) + ',' + yOf(v); }).join(' ');

		const svg = svgEl('svg', { viewBox: '0 0 ' + w + ' ' + hgt, role: 'img', 'aria-label': metric + ' per day', style: 'width:100%;height:auto;background:#fff;border:1px solid #e2e8f0;border-radius:8px;' }, []);
		[0, 0.5, 1].forEach(function (f) {
			const y = yOf(maxV * f);
			svg.appendChild(svgEl('line', { x1: padL, y1: y, x2: w - padR, y2: y, stroke: '#e2e8f0', 'stroke-width': 1 }));
			const t = svgEl('text', { x: padL - 6, y: y + 4, 'text-anchor': 'end', 'font-size': 11, fill: '#64748b' }, []);
			t.textContent = fmtNum(Math.round(maxV * f));
			svg.appendChild(t);
		});
		svg.appendChild(svgEl('polygon', { fill: color, 'fill-opacity': 0.08, points: padL + ',' + (hgt - padB) + ' ' + pts + ' ' + Math.round(padL + (daily.length - 1) * stepX) + ',' + (hgt - padB) }));
		svg.appendChild(svgEl('polyline', { fill: 'none', stroke: color, 'stroke-width': 2.5, 'stroke-linejoin': 'round', points: pts }));
		[0, Math.floor((daily.length - 1) / 2), daily.length - 1].forEach(function (i) {
			const t = svgEl('text', { x: Math.round(padL + i * stepX), y: hgt - 8, 'text-anchor': i === 0 ? 'start' : (i === daily.length - 1 ? 'end' : 'middle'), 'font-size': 11, fill: '#64748b' }, []);
			t.textContent = daily[i].date;
			svg.appendChild(t);
		});
		daily.forEach(function (d, i) {
			const dot = svgEl('circle', { cx: Math.round(padL + i * stepX), cy: yOf(vals[i]), r: daily.length > 40 ? 2 : 3.5, fill: color }, []);
			const tip = svgEl('title', {}, []);
			tip.textContent = d.date + ': ' + fmtNum(vals[i]);
			dot.appendChild(tip);
			svg.appendChild(dot);
		});
		return svg;
	}

	function statCard(label, value, prev, color, lowerIsBetter, suffix) {
		let delta = null;
		if (prev !== null && prev !== undefined && Number(prev) > 0) {
			const pct = ((Number(value) - Number(prev)) / Number(prev)) * 100;
			const good = lowerIsBetter ? pct < 0 : pct > 0;
			delta = h('span', { style: 'font-size:12px;font-weight:600;margin-left:8px;color:' + (Math.abs(pct) < 0.05 ? '#64748b' : (good ? '#15803d' : '#b91c1c')) }, (pct > 0 ? '\u25B2 ' : (pct < 0 ? '\u25BC ' : '')) + Math.abs(pct).toFixed(1) + '%');
		}
		return h('div', { className: 'vsa-seo-section-card' }, [
			h('div', { className: 'vsa-seo-help' }, label),
			h('div', null, [h('strong', { style: 'font-size:24px;color:' + color + ';' }, (typeof value === 'number' && !suffix ? fmtNum(value) : String(value)) + (suffix || '')), delta]),
			h('div', { className: 'vsa-seo-help' }, prev !== null && prev !== undefined ? 'Previous: ' + (suffix ? prev + suffix : fmtNum(prev)) : '')
		]);
	}

	function statTable(title, cols, rows, empty) {
		return h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:18px;' }, [
			h('h3', null, title),
			rows.length ? h('div', { className: 'vsa-seo-table-wrap' }, [
				h('table', { className: 'vsa-seo-table' }, [
					h('thead', null, [h('tr', null, cols.map(function (c) { return h('th', null, c); }))]),
					h('tbody', null, rows.map(function (r) { return h('tr', null, r.map(function (cell) { return h('td', null, cell); })); }))
				])
			]) : h('p', { className: 'vsa-seo-help' }, empty || 'No data for this period.')
		]);
	}

	function copyText(text, btn) {
		const done = function () {
			if (btn) {
				const old = btn.textContent;
				btn.textContent = 'Copied!';
				window.setTimeout(function () { btn.textContent = old; }, 1500);
			}
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done, function () {});
		} else {
			const ta = document.createElement('textarea');
			ta.value = text;
			document.body.appendChild(ta);
			ta.select();
			try { document.execCommand('copy'); done(); } catch (e) { /* ignore */ }
			document.body.removeChild(ta);
		}
	}

	function gscLink(href, label) {
		return h('a', { href: href, target: '_blank', rel: 'noopener noreferrer' }, label);
	}

	async function connectGoogle() {
		if (state.isSaving) {
			return;
		}
		if (!state.integrations.gsc_client_id || !state.integrations.gsc_client_secret) {
			showNotice('Please paste your Client ID and Client Secret first (steps 4 and 5).', true);
			return;
		}
		state.isSaving = true;
		render();
		try {
			if (!state.modules.search_console) {
				state.modules.search_console = true;
				const m = await apiPost('settings', { section: 'modules', data: state.modules });
				if (m && m.data) { state.modules = Object.assign({}, m.data); }
				snapshots.modules = JSON.stringify(state.modules);
			}
			const res = await apiPost('settings', { section: 'integrations', data: state.integrations });
			if (res && res.data) { state.integrations = Object.assign({}, res.data); }
			snapshots.integrations = JSON.stringify(state.integrations);
			const auth = await apiGet('gsc/auth-url');
			if (auth && auth.url) {
				window.location.href = auth.url;
				return;
			}
			showNotice('Could not start the Google sign-in. Please check the Client ID.', true);
		} catch (err) {
			showNotice(err.message || cfg.i18n.error, true);
		} finally {
			state.isSaving = false;
			render();
		}
	}

	function renderGscSetupGuide() {
		const redirect = cfg.gscRedirect || '';
		const step = function (n, title, body) {
			return h('li', { style: 'margin:0 0 14px 0;' }, [
				h('strong', null, 'Step ' + n + ': ' + title),
				h('div', { style: 'margin-top:4px;' }, body)
			]);
		};

		return h('div', { className: 'vsa-seo-section-card' }, [
			h('h3', null, 'Connect Google Search Console (free, about 10 minutes, one time)'),
			h('p', null, 'You already use Search Console, so your data is ready. Google only asks each website to create its own free access key so this plugin can read it. It does not cost anything, and you do not need to enable billing or enter a card.'),
			h('ol', { style: 'margin:16px 0 0 0;padding:0;list-style:none;' }, [
				step(1, 'Create a project', ['Open ', gscLink('https://console.cloud.google.com/projectcreate', 'Create project'), ', sign in with the Google account that owns your Search Console, give it any name (for example "My Website SEO") and click Create. Skip any offer of a free trial or billing.']),
				step(2, 'Turn on the Search Console API', ['Open ', gscLink('https://console.cloud.google.com/apis/library/searchconsole.googleapis.com', 'Google Search Console API'), ' and click Enable.']),
				step(3, 'Set up the consent screen', ['Open ', gscLink('https://console.cloud.google.com/apis/credentials/consent', 'OAuth consent screen'), '. Choose External, enter an app name and your email, and save. Under Test users, add your own Google email. The app can stay in Testing mode.']),
				step(4, 'Create the access key', [
					'Open ', gscLink('https://console.cloud.google.com/apis/credentials', 'Credentials'), ', click Create credentials, then OAuth client ID, and choose Web application. Under Authorized redirect URIs click Add URI and paste this address:',
					h('div', { style: 'display:flex;gap:8px;align-items:center;margin-top:6px;flex-wrap:wrap;' }, [
						h('code', { style: 'word-break:break-all;' }, redirect),
						h('button', { type: 'button', className: 'button button-secondary', onClick: function (e) { copyText(redirect, e.currentTarget); } }, 'Copy')
					]),
					h('div', { style: 'margin-top:6px;' }, 'Click Create. Google shows a Client ID and a Client Secret.')
				]),
				step(5, 'Paste them here', [
					textField('integrations', 'gsc_client_id', 'Client ID', ''),
					textField('integrations', 'gsc_client_secret', 'Client Secret', '', 'password'),
					textField('integrations', 'gsc_site_url', 'Your property', 'Use the exact property shown in Search Console, for example https://example.com/ or sc-domain:example.com.')
				]),
				step(6, 'Connect', [
					h('button', { type: 'button', className: 'button button-primary', disabled: state.isSaving, onClick: connectGoogle }, state.isSaving ? 'Please wait...' : 'Save and connect with Google'),
					h('div', { className: 'vsa-seo-help', style: 'margin-top:6px;' }, 'Google may show "This app isn\'t verified". Click Advanced, then Go to your app (unsafe). This is your own app, so it is safe.')
				])
			]),
			h('details', { style: 'margin-top:12px;' }, [
				h('summary', null, 'Something went wrong?'),
				h('ul', { style: 'margin:8px 0 0 18px;list-style:disc;' }, [
					h('li', null, '"redirect_uri_mismatch": the address in step 4 must match exactly, with no spaces or missing parts.'),
					h('li', null, '"access_denied" or "app not verified": add your email under Test users (step 3), then try again.'),
					h('li', null, '"No data" or "permission" error: your property must be the exact one in Search Console, and the signed-in Google account must own it.')
				])
			])
		]);
	}

	const ISO3_TO_ISO2 = {ind:'IN',usa:'US',gbr:'GB',can:'CA',aus:'AU',are:'AE',sau:'SA',pak:'PK',bgd:'BD',lka:'LK',npl:'NP',sgp:'SG',mys:'MY',idn:'ID',phl:'PH',tha:'TH',vnm:'VN',chn:'CN',jpn:'JP',kor:'KR',hkg:'HK',twn:'TW',deu:'DE',fra:'FR',ita:'IT',esp:'ES',prt:'PT',nld:'NL',bel:'BE',che:'CH',aut:'AT',swe:'SE',nor:'NO',dnk:'DK',fin:'FI',irl:'IE',pol:'PL',rou:'RO',ukr:'UA',rus:'RU',tur:'TR',isr:'IL',irn:'IR',irq:'IQ',egy:'EG',zaf:'ZA',nga:'NG',ken:'KE',gha:'GH',eth:'ET',mar:'MA',dza:'DZ',tun:'TN',bra:'BR',arg:'AR',mex:'MX',col:'CO',chl:'CL',per:'PE',ven:'VE',nzl:'NZ',qat:'QA',kwt:'KW',omn:'OM',bhr:'BH',jor:'JO',lbn:'LB',mmr:'MM',khm:'KH',afg:'AF',uzb:'UZ',kaz:'KZ',grc:'GR',hun:'HU',cze:'CZ',bgr:'BG',srb:'RS',hrv:'HR',svk:'SK',ltu:'LT',lva:'LV',est:'EE',mus:'MU'};

	function renderAnalyticsTab() {
		if (!state.gscReport.loaded && !state.gscReport.loading) {
			loadGscReport();
		}

		const rep = state.gscReport.data;
		const connected = rep && rep.connected;
		const origin = window.location.origin;
		let regionNames = null;
		try { regionNames = new Intl.DisplayNames(['en'], { type: 'region' }); } catch (e) { regionNames = null; }

		const rangeBtns = [7, 28, 90].map(function (d) {
			return h('button', {
				type: 'button',
				className: 'button ' + (state.gscDays === d ? 'button-primary' : 'button-secondary'),
				onClick: function () {
					if (state.gscDays !== d) {
						state.gscDays = d;
						state.gscReport.loaded = false;
						loadGscReport();
					}
				}
			}, 'Last ' + d + ' days');
		});

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Website Statistics (Google Search Console)'),
					h('p', { className: 'vsa-seo-panel-desc' }, connected && rep.range
						? 'Search performance from ' + rep.range.start + ' to ' + rep.range.end + ', compared with the previous ' + rep.days + ' days. Search Console data lags by about two days.'
						: 'Clicks, impressions, CTR, average position, top queries, top pages, devices and countries, rendered locally with no external chart libraries.')
				]),
				connected ? h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;' }, rangeBtns.concat([
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: function () {
							state.gscForceRefresh = true;
							state.gscReport.loaded = false;
							loadGscReport();
						}
					}, 'Refresh'),
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: async function () {
							await apiPost('gsc/disconnect', {});
							state.gscReport.loaded = false;
							loadGscReport();
						}
					}, 'Disconnect')
				])) : null
			]),
			state.gscReport.loading ? h('p', null, 'Loading Search Console data...') : null,
			state.gscReport.error ? h('div', { className: 'notice notice-warning inline' }, [h('p', null, state.gscReport.error)]) : null,
			!state.gscReport.loading && !connected ? renderGscSetupGuide() : null,
			connected && rep.summary && !state.gscReport.loading ? h('div', null, [
				h('div', { className: 'vsa-seo-module-grid', style: 'margin-bottom:18px;' }, [
					statCard('Total Clicks', rep.summary.clicks, rep.previous ? rep.previous.clicks : null, '#1d4ed8', false),
					statCard('Total Impressions', rep.summary.impressions, rep.previous ? rep.previous.impressions : null, '#0f172a', false),
					statCard('Average CTR', rep.summary.ctr, rep.previous ? rep.previous.ctr : null, '#15803d', false, '%'),
					statCard('Average Position', rep.summary.position, rep.previous ? rep.previous.position : null, '#b45309', true)
				]),
				h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:18px;' }, [
					h('h3', null, 'Clicks per Day'),
					renderGscSvgChart(rep.daily || [], 'clicks', '#1d4ed8')
				]),
				h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:18px;' }, [
					h('h3', null, 'Impressions per Day'),
					renderGscSvgChart(rep.daily || [], 'impressions', '#0f766e')
				]),
				statTable('Top Search Queries', ['Query', 'Clicks', 'Impressions', 'CTR', 'Avg Position'], (rep.queries || []).map(function (q) {
					return [q.query, fmtNum(q.clicks), fmtNum(q.impressions), q.ctr + '%', String(q.position)];
				})),
				statTable('Top Pages', ['Page', 'Clicks', 'Impressions', 'CTR', 'Avg Position'], (rep.pages || []).map(function (pg) {
					const path = String(pg.page || '').replace(origin, '') || '/';
					return [h('a', { href: pg.page, target: '_blank', rel: 'noopener noreferrer' }, path), fmtNum(pg.clicks), fmtNum(pg.impressions), pg.ctr + '%', String(pg.position)];
				})),
				h('div', { className: 'vsa-seo-form-grid' }, [
					statTable('Devices', ['Device', 'Clicks', 'Impressions', 'CTR'], (rep.devices || []).map(function (dv) {
						const name = String(dv.device || '').toLowerCase();
						return [name.charAt(0).toUpperCase() + name.slice(1), fmtNum(dv.clicks), fmtNum(dv.impressions), dv.ctr + '%'];
					})),
					statTable('Top Countries', ['Country', 'Clicks', 'Impressions', 'CTR'], (rep.countries || []).map(function (c) {
						const code = String(c.country || '').toUpperCase();
						let name = code;
						const iso2 = code.length === 3 ? (ISO3_TO_ISO2[code.toLowerCase()] || '') : code;
						try { name = regionNames && iso2 ? (regionNames.of(iso2) || code) : code; } catch (e) { name = code; }
						return [name, fmtNum(c.clicks), fmtNum(c.impressions), c.ctr + '%'];
					}))
				])
			]) : null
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
		const gscEnabled = Boolean(state.modules.search_console);

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Optional BYOK Content AI & Google Search Console'),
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
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('div', { style: 'display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px;' }, [
						h('h3', { style: 'margin:0;' }, 'Google Search Console (BYO Google Cloud OAuth 2.0)'),
						!gscEnabled ? h('button', {
							type: 'button',
							className: 'button button-secondary button-small',
							onClick: function () {
								state.modules.search_console = true;
								saveSection('modules');
							}
						}, 'Enable Search Console Module') : h('span', { className: 'vsa-seo-status-chip is-ready' }, 'Module Enabled')
					]),
					h('div', { className: 'vsa-seo-guide-box' }, [
						h('h4', null, 'Beginner Guide: Connect Google Search Console (100% Free)'),
						h('ol', null, [
							h('li', null, 'Open Google Cloud Console, create/select a project, and enable the Google Search Console API.'),
							h('li', null, 'Under Credentials → Create Credentials → OAuth client ID (Application type: Web application).'),
							h('li', null, [
								'Add this Authorized Redirect URI: ',
								h('code', null, cfg.gscRedirect || '')
							]),
							h('li', null, 'Paste Client ID & Client Secret below, click Save Changes, then click "Authorize in Analytics (GSC)".')
						]),
						h('div', { className: 'vsa-seo-guide-actions' }, [
							h('a', {
								href: 'https://console.cloud.google.com/apis/library/searchconsole.googleapis.com',
								target: '_blank',
								rel: 'noopener noreferrer',
								className: 'button button-secondary button-small'
							}, 'Enable Search Console API ↗'),
							h('a', {
								href: 'https://console.cloud.google.com/apis/credentials',
								target: '_blank',
								rel: 'noopener noreferrer',
								className: 'button button-secondary button-small'
							}, 'Open Google Cloud Credentials ↗'),
							h('button', {
								type: 'button',
								className: 'button button-secondary button-small',
								onClick: function () {
									if (navigator.clipboard && cfg.gscRedirect) {
										navigator.clipboard.writeText(cfg.gscRedirect);
										showNotice('Authorized Redirect URI copied to clipboard.', false);
									}
								}
							}, 'Copy Redirect URI'),
							h('button', {
								type: 'button',
								className: 'button button-primary button-small',
								onClick: function () {
									state.activeTab = 'analytics';
									render();
								}
							}, 'Go to Analytics (GSC)')
						])
					]),
					textField('integrations', 'gsc_client_id', 'Google OAuth Client ID', 'Paste the Client ID from Google Cloud Console.'),
					textField('integrations', 'gsc_client_secret', 'Google OAuth Client Secret', 'Masked when saved.', 'password'),
					textField('integrations', 'gsc_site_url', 'Verified Property URL', 'Example: https://example.com/ or sc-domain:example.com', 'url')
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
			case 'analytics':
				view = renderAnalyticsTab();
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

	(function () {
		const q = new URLSearchParams(window.location.search);
		const flag = q.get('vsa_gsc');
		const gerr = q.get('error');
		if (flag === 'connected') {
			showNotice('Google Search Console connected. Loading your statistics...', false);
		} else if (flag === 'error') {
			showNotice('Google could not connect. Please check your Client ID, Client Secret and redirect address (see "Something went wrong?").', true);
		} else if (gerr === 'access_denied') {
			showNotice('Access was not granted. Add your Google email as a Test user in step 3 and try again.', true);
		}
	}());
	bindTabNavigation();
	render();
	// Warm the importer detection in the background so the Import tab opens instantly.
	window.setTimeout(function () {
		if (!state.importDetect) {
			loadImportDetect();
		}
	}, 400);
})();
