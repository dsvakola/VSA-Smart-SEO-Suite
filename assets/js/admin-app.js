(function () {
	'use strict';

	const { el: h, request, copyText } = window.VsaSeoCommon;
	const cfg = window.vsaSeoAdminData || {};
	const root = document.getElementById('vsa-seo-admin-root');
	const wrap = document.querySelector('.vsa-seo-wrap');
	const banner = document.getElementById('vsa-seo-notice-banner');
	const bannerText = document.getElementById('vsa-seo-notice-text');
	const bannerClose = document.getElementById('vsa-seo-notice-close');

	if (!root || !wrap) {
		return;
	}

	const NEW_REDIRECT = { id: 0, source_url: '', match_type: 'exact', destination_url: '', status_code: 301, status: 'active' };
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
		redirectForm: Object.assign({}, NEW_REDIRECT),
		csvImportText: '',
		logs404Data: { items: [], total: 0, page: 1, pages: 1, loaded: false, search: '', orderby: 'last_seen' },
		selected404: [],
		quickRedirect: null,
		wizardStep: 1,
		importDetect: null,
		importStatus: { running: false, progress: 0, message: '', source: '' },
		siteCheck: { items: null, loading: false, stale: true, error: '', showPassed: false },
		wizardDone: Boolean(cfg.wizardDone),
		savedModule: '',
		isSaving: false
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

	function apiGet(endpoint) {
		return request(cfg, 'GET', endpoint);
	}

	function apiDelete(endpoint) {
		return request(cfg, 'DELETE', endpoint);
	}

	function apiPost(endpoint, payload) {
		return request(cfg, 'POST', endpoint, payload);
	}

	/** Stores one section on the server and takes over the values that the server has cleaned. */
	async function storeSection(section, data) {
		const res = await apiPost('settings', { section: section, data: data || state[section] });
		if (res && res.data) {
			state[section] = Object.assign({}, res.data);
		}
		snapshots[section] = JSON.stringify(state[section]);
		state.siteCheck.stale = true;
		return res;
	}

	let optionQueue = Promise.resolve();

	/**
	 * Saves one option at once and returns whether that worked. What else was changed in its section stays unsaved.
	 *
	 * One request waits for the other, because two at the same time would overwrite each other on the server.
	 */
	function saveOption(section, key, value) {
		optionQueue = optionQueue.then(async function () {
			try {
				const res = await apiPost('settings', { section: section, data: { [key]: value } });
				const saved = JSON.parse(snapshots[section]);
				saved[key] = res.data[key];
				snapshots[section] = JSON.stringify(saved);
				state[section][key] = res.data[key];
				state.siteCheck.stale = true;
				return true;
			} catch (err) {
				showNotice(err.message, true);
				return false;
			}
		});
		return optionQueue;
	}

	// These modules have their own entry in the menu, which only a new page load shows or hides.
	const MODULES_IN_MENU = ['redirections', 'monitor_404', 'role_manager'];

	/** Switches a module on or off at once. */
	async function switchModule(id, isOn) {
		if (await saveOption('modules', id, isOn)) {
			state.savedModule = id;
			if (MODULES_IN_MENU.indexOf(id) !== -1) {
				window.location.reload();
				return;
			}
		}
		render();
	}

	/** Takes over settings that changed on the server, for example by an import, and keeps what was edited here. */
	async function refreshSettings() {
		const fresh = await apiGet('settings');
		Object.keys(fresh).forEach(function (section) {
			const before = JSON.parse(snapshots[section]);
			const merged = {};
			Object.keys(fresh[section]).forEach(function (key) {
				const edited = JSON.stringify(state[section][key]) !== JSON.stringify(before[key]);
				merged[key] = edited ? state[section][key] : fresh[section][key];
			});
			state[section] = merged;
			snapshots[section] = JSON.stringify(fresh[section]);
		});
	}

	async function saveSection(section) {
		if (state.isSaving) {
			return;
		}
		state.isSaving = true;
		render();

		try {
			const res = await storeSection(section);
			showNotice((res && res.message) || cfg.i18n.saved, false);
		} catch (err) {
			showNotice(err.message, true);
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
			showNotice(err.message, true);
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
				'data-save': section,
				disabled: state.isSaving || !dirty,
				onClick: onSave
			}, btnLabel)
		);

		return h('div', { className: 'vsa-seo-actions-bar' + (dirty ? ' is-dirty' : ''), 'data-save-bar': section }, children);
	}

	/** Says that a module is off, with a button for those who may switch it on. */
	function moduleOffNotice(id, text) {
		if (state.modules[id]) {
			return null;
		}
		return h('div', { className: 'notice notice-warning inline', style: 'margin:0 0 16px;' }, [
			h('p', null, [
				text + ' ',
				cfg.canManage ? h('button', {
					type: 'button',
					className: 'button button-small',
					disabled: state.isSaving,
					onClick: function () { switchModule(id, true); }
				}, 'Switch On') : 'An administrator can switch it on.'
			])
		]);
	}

	/** One checkbox for every kind of content, for the settings that have a list of post types. */
	function postTypeBoxes(section) {
		return Object.keys(cfg.postTypes).map(function (type) {
			return h('label', { className: 'vsa-seo-check is-inline' }, [
				h('input', {
					type: 'checkbox',
					checked: state[section].post_types.indexOf(type) !== -1,
					onChange: function (e) {
						const chosen = state[section].post_types.filter(function (t) { return t !== type; });
						if (e.target.checked) {
							chosen.push(type);
						}
						// In a fixed order, so that a box that was ticked by mistake and cleared again is no change.
						state[section].post_types = Object.keys(cfg.postTypes).filter(function (t) { return chosen.includes(t); });
						updateSaveButtonState(section);
					}
				}),
				cfg.postTypes[type]
			]);
		});
	}

	/**
	 * A table that turns into a list on narrow screens, where every cell shows the name of its column.
	 *
	 * columns: [name, style, true if the cells hold long addresses that may be cut anywhere]
	 */
	function dataTable(columns, rows) {
		rows.forEach(function (row) {
			Array.from(row.cells).forEach(function (cell, i) {
				if (cell.colSpan === 1) {
					cell.setAttribute('data-label', columns[i][0]);
					cell.classList.toggle('is-address', Boolean(columns[i][2]));
				}
			});
		});
		return h('div', { className: 'vsa-seo-table-wrap' }, [
			h('table', { className: 'vsa-seo-table vsa-seo-table-stack' }, [
				h('thead', null, [h('tr', null, columns.map(function (c) { return h('th', { style: c[1] || null }, c[0]); }))]),
				h('tbody', null, rows)
			])
		]);
	}

	/** Buttons to move through a long list. */
	function pager(list, goTo) {
		const page = Number(list.page) || 1;
		const pages = Number(list.pages) || 1;
		if (pages < 2) {
			return null;
		}
		return h('div', { className: 'vsa-seo-pager' }, [
			h('button', { type: 'button', className: 'button', disabled: page <= 1, onClick: function () { goTo(page - 1); } }, 'Previous'),
			h('span', { className: 'vsa-seo-help' }, 'Page ' + page + ' of ' + pages + ' \u00B7 ' + fmtNum(list.total) + ' entries'),
			h('button', { type: 'button', className: 'button', disabled: page >= pages, onClick: function () { goTo(page + 1); } }, 'Next')
		]);
	}

	/** Opens another tab of this page. */
	function openTab(slug) {
		const link = document.querySelector('.vsa-seo-tab[data-tab="' + slug + '"]');
		if (link) {
			link.click();
			window.scrollTo({ top: 0 });
		}
	}

	/** A button that opens a tab of this page or a screen of WordPress. */
	function linkButton(link, isPrimary) {
		const className = 'button ' + (isPrimary ? 'button-primary' : 'button-secondary');
		return link.tab
			? h('button', { type: 'button', className: className, onClick: function () { openTab(link.tab); } }, link.label)
			: h('a', { href: link.url, className: className }, link.label);
	}

	/** Text that the user needs somewhere else, with a button to copy it. */
	function copyBox(text) {
		return h('div', { className: 'vsa-seo-copy-box' }, [
			h('code', null, text),
			h('button', {
				type: 'button',
				className: 'button button-small',
				onClick: function (e) { copyText(text, e.currentTarget); }
			}, 'Copy')
		]);
	}

	async function completeWizard() {
		const res = await apiPost('wizard/complete', {});
		state.wizardDone = true;
		return res;
	}

	function renderWelcomeCard() {
		if (state.wizardDone) {
			return null;
		}
		return h('section', { className: 'vsa-seo-panel vsa-seo-welcome' }, [
			h('h2', null, 'Welcome! Start here'),
			h('p', null, 'The plugin is already at work: your pages have titles, descriptions, social cards and a sitemap. The Setup Wizard asks a few questions about your site, so that search engines present it the way you want. It takes about two minutes, and you can change everything later.'),
			h('div', { className: 'vsa-seo-button-row' }, [
				linkButton({ label: 'Start the Setup Wizard', tab: 'wizard' }, true),
				h('button', {
					type: 'button',
					className: 'button button-secondary',
					onClick: async function () {
						try {
							await completeWizard();
							render();
						} catch (err) {
							showNotice(err.message, true);
						}
					}
				}, 'Skip')
			])
		]);
	}

	async function loadSiteCheck(payload) {
		const check = state.siteCheck;
		if (check.loading) {
			return;
		}
		check.loading = true;
		check.stale = false;
		check.error = '';
		drawSiteCheck();
		try {
			const res = await (payload ? apiPost('site-check', payload) : apiGet('site-check'));
			check.items = res.items;
		} catch (err) {
			check.error = err.message;
		}
		check.loading = false;
		drawSiteCheck();
	}

	/** Draws only this card again: nothing else may jump while the user is about to click on it. */
	function drawSiteCheck() {
		const card = document.getElementById('vsa-site-check');
		if (card) {
			card.replaceWith(renderSiteCheck());
		}
	}

	function renderSiteCheck() {
		const check = state.siteCheck;
		const items = check.items || [];
		const open = items.filter(function (item) { return item.status !== 'ok'; });
		const passed = items.filter(function (item) { return item.status === 'ok'; });
		const labels = { problem: 'Problem', todo: 'To do', tip: 'Tip' };
		let chip = null;
		if (check.items) {
			chip = open.length
				? h('span', { className: 'vsa-seo-status-chip is-open' }, open.length + ' to do')
				: h('span', { className: 'vsa-seo-status-chip is-ready' }, 'All good');
		}

		return h('section', { className: 'vsa-seo-panel', id: 'vsa-site-check' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, ['Site Check ', chip]),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Looks for common mistakes that keep a website out of Google.')
				]),
				h('button', {
					type: 'button',
					className: 'button button-secondary',
					disabled: check.loading,
					onClick: function () { loadSiteCheck(); }
				}, 'Check Again')
			]),
			check.error ? h('p', { className: 'vsa-seo-help' }, 'The check could not run: ' + check.error) : null,
			!check.items && !check.error ? h('p', { className: 'vsa-seo-help' }, 'Checking your site\u2026') : null,
			open.length ? h('ul', { className: 'vsa-seo-checks' }, open.map(function (item) {
				return h('li', { className: 'is-' + item.status, 'data-check': item.id }, [
					h('span', { className: 'vsa-seo-check-label' }, labels[item.status]),
					h('div', null, [
						h('strong', null, item.title),
						h('p', null, item.text),
						item.code ? copyBox(item.code) : null,
						h('div', { className: 'vsa-seo-button-row' }, item.links.map(function (link, i) {
							return linkButton(link, i === 0);
						}).concat(item.status === 'tip' ? [h('button', {
							type: 'button',
							className: 'button button-secondary',
							disabled: check.loading,
							onClick: function () { loadSiteCheck({ id: item.id, done: true }); }
						}, 'Already Done')] : []))
					])
				]);
			})) : null,
			passed.length ? h('details', {
				className: 'vsa-seo-passed',
				open: check.showPassed ? 'open' : null,
				onToggle: function (e) { check.showPassed = e.currentTarget.open; }
			}, [
				h('summary', null, passed.length === 1 ? '1 check passed' : passed.length + ' checks passed'),
				h('ul', null, passed.map(function (item) {
					return h('li', { 'data-check': item.id }, [
						h('span', { className: 'dashicons dashicons-yes', 'aria-hidden': 'true' }),
						item.title,
						item.id === 'submission' ? h('button', {
							type: 'button',
							className: 'button-link',
							onClick: function () { loadSiteCheck({ id: item.id, done: false }); }
						}, 'Undo') : null
					]);
				}))
			]) : null
		]);
	}

	// Where the settings of a module are.
	const MODULE_TABS = {
		titles_meta: 'titles',
		schema: 'general',
		breadcrumbs: 'general',
		image_seo: 'general',
		sitemap: 'sitemaps',
		instant_indexing: 'sitemaps',
		auto_audit: 'audit',
		statistics: 'statistics',
		related_posts: 'related',
		redirections: 'redirections',
		monitor_404: 'monitor404',
		content_ai: 'integrations',
		role_manager: 'roles'
	};

	function renderDashboardTab() {
		if (state.siteCheck.stale) {
			loadSiteCheck();
		}
		const categories = [
			{ id: 'all', label: 'All' },
			{ id: 'on_page', label: 'Your Content' },
			{ id: 'technical', label: 'Search Engines & Visitors' },
			{ id: 'integrations', label: 'Other Services' },
			{ id: 'tools', label: 'Tools' }
		];

		const q = state.searchTerm.trim().toLowerCase();
		const filtered = cfg.catalog.filter(function (mod) {
			const matchCat = state.filterCat === 'all' || mod.category === state.filterCat;
			return matchCat && (mod.name + ' ' + mod.description).toLowerCase().indexOf(q) !== -1;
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
				id: 'vsa-module-search',
				type: 'search',
				className: 'vsa-seo-search-input',
				placeholder: 'Find a module...',
				'aria-label': 'Find a module',
				value: state.searchTerm,
				onInput: function (e) {
					state.searchTerm = e.target.value;
					render();
				}
			})
		]);

		const grid = h('div', { className: 'vsa-seo-module-grid' }, filtered.map(function (mod) {
			const enabled = Boolean(state.modules[mod.id]);
			const tab = MODULE_TABS[mod.id];

			return h('div', {
				className: 'vsa-seo-module-card' + (enabled ? ' is-enabled' : ''),
				'data-module': mod.id
			}, [
				h('div', { className: 'vsa-seo-module-top' }, [
					h('div', null, [
						h('h3', { className: 'vsa-seo-module-title' }, mod.name),
						h('p', { className: 'vsa-seo-module-desc' }, mod.description)
					]),
					h('label', { className: 'vsa-seo-switch' }, [
						h('input', {
							id: 'vsa-module-' + mod.id,
							type: 'checkbox',
							'aria-label': mod.name,
							checked: enabled,
							onChange: function (e) { switchModule(mod.id, e.target.checked); }
						}),
						h('span', { className: 'vsa-seo-slider' })
					])
				]),
				h('div', { className: 'vsa-seo-module-meta' }, [
					h('span', null, (enabled ? 'On' : 'Off') + (state.savedModule === mod.id ? ' (saved)' : '')),
					tab && document.querySelector('.vsa-seo-tab[data-tab="' + tab + '"]')
						? h('button', { type: 'button', className: 'button-link', onClick: function () { openTab(tab); } }, 'Settings')
						: null
				])
			]);
		}));

		return h('div', { className: 'vsa-seo-stack' }, [
			renderWelcomeCard(),
			renderSiteCheck(),
			h('section', { className: 'vsa-seo-panel' }, [
				h('div', { className: 'vsa-seo-panel-header' }, [
					h('div', null, [
						h('h2', null, 'Modules'),
						h('p', { className: 'vsa-seo-panel-desc' }, 'Every module does one job. Switch off what you do not need. A switch is saved at once.')
					])
				]),
				filterBar,
				filtered.length ? grid : h('p', { className: 'vsa-seo-help' }, 'No module matches this search.')
			])
		]);
	}

	function help(text) {
		return text ? h('p', { className: 'vsa-seo-help' }, text) : null;
	}

	/** A link to a page outside of WordPress. */
	function outLink(url, label) {
		return h('a', { href: url, target: '_blank', rel: 'noopener noreferrer' }, label);
	}

	/** options: help, type, placeholder, rows (makes a text area), clean (tidies the value when the field is left) */
	function textField(section, key, label, options) {
		const id = 'vsa-field-' + section + '-' + key;
		const opt = options || {};
		const value = state[section][key] || '';
		const attrs = {
			id: id,
			placeholder: opt.placeholder || null,
			onInput: function (e) {
				state[section][key] = opt.type === 'number' ? Number(e.target.value) : e.target.value;
				updateSaveButtonState(section);
			},
			onChange: opt.clean ? function (e) {
				e.target.value = opt.clean(e.target.value);
				state[section][key] = e.target.value;
				updateSaveButtonState(section);
			} : null
		};
		return h('div', { className: 'vsa-seo-field' }, [
			h('label', { for: id }, label),
			h('div', null, [
				opt.rows
					? h('textarea', Object.assign(attrs, { rows: opt.rows }), value)
					: h('input', Object.assign(attrs, { type: opt.type || 'text', value: value })),
				help(opt.help)
			])
		]);
	}

	function checkboxField(section, key, label, desc) {
		const id = 'vsa-chk-' + section + '-' + key;
		return h('div', { className: 'vsa-seo-field' }, [
			h('label', { for: id }, label),
			h('div', null, [
				h('label', { className: 'vsa-seo-check' }, [
					h('input', {
						id: id,
						type: 'checkbox',
						checked: Boolean(state[section][key]),
						onChange: function (e) {
							state[section][key] = e.target.checked;
							updateSaveButtonState(section);
						}
					}),
					h('span', null, desc)
				])
			])
		]);
	}

	function selectField(section, key, label, choices, helpText) {
		const id = 'vsa-field-' + section + '-' + key;
		return h('div', { className: 'vsa-seo-field' }, [
			h('label', { for: id }, label),
			h('div', null, [
				h('select', {
					id: id,
					onChange: function (e) {
						state[section][key] = e.target.value;
						render();
					}
				}, choices.map(function (choice) {
					return h('option', { value: choice[0], selected: state[section][key] === choice[0] }, choice[1]);
				})),
				help(helpText)
			])
		]);
	}

	function mediaField(section, key, label, helpText) {
		const id = 'vsa-media-' + section + '-' + key;
		const value = state[section][key] || '';
		return h('div', { className: 'vsa-seo-field' }, [
			h('label', { for: id }, label),
			h('div', null, [
				value ? h('img', { src: value, alt: '', className: 'vsa-seo-media-preview' }) : null,
				h('div', { className: 'vsa-seo-media-row' }, [
					h('input', {
						id: id,
						type: 'url',
						value: value,
						placeholder: 'No image selected',
						onInput: function (e) {
							state[section][key] = e.target.value;
							updateSaveButtonState(section);
						},
						onChange: function () { render(); }
					}),
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: function () {
							if (!window.wp || !window.wp.media) {
								return;
							}
							const frame = window.wp.media({
								title: cfg.i18n.selectImage,
								button: { text: cfg.i18n.useImage },
								library: { type: 'image' },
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
					}, 'Select Image'),
					value ? h('button', {
						type: 'button',
						className: 'button button-link-delete',
						onClick: function () {
							state[section][key] = '';
							render();
						}
					}, 'Remove') : null
				]),
				help(helpText)
			])
		]);
	}

	function updateSaveButtonState(section) {
		const bar = root.querySelector('[data-save-bar="' + section + '"]');
		if (bar) {
			const dirty = isSectionDirty(section);
			bar.classList.toggle('is-dirty', dirty);
			bar.querySelector('[data-save]').disabled = state.isSaving || !dirty;
		}
	}

	function siteTypeField() {
		return selectField('general', 'site_type', 'This Site Is About', [
			['organization', 'A business, school or other organization'],
			['person', 'A person (blog, portfolio)']
		]);
	}

	function siteNameField() {
		return state.general.site_type === 'person'
			? textField('general', 'person_name', 'Name of the Person', { help: 'Search engines show your site under this name.' })
			: textField('general', 'organization_name', 'Name of the Organization', { help: 'Search engines show your site under this name.' });
	}

	function logoField() {
		return mediaField('general', 'organization_logo', state.general.site_type === 'person' ? 'Photo or Logo' : 'Logo',
			state.general.site_type === 'person' ? 'A photo of the person, or a logo.' : 'Leave this empty to use the logo of your theme or your site icon.');
	}

	/** The code alone, also when the whole tag was pasted. */
	function verificationCode(text) {
		const match = text.match(/\bcontent\s*=\s*["']?([^"'\s>]+)/i);
		return (match ? match[1] : text).trim();
	}

	function googleCodeField() {
		return textField('general', 'google_verification', 'Google Code', {
			placeholder: 'Paste the code or the whole tag here',
			clean: verificationCode,
			help: h('span', null, [
				'In ',
				outLink('https://search.google.com/search-console', 'Google Search Console'),
				', add your site as "URL prefix", choose "HTML tag" and copy the tag. Paste it here, save, and then press "Verify" at Google.'
			])
		});
	}

	function bingCodeField() {
		return textField('general', 'bing_verification', 'Bing Code', {
			placeholder: 'Paste the code or the whole tag here',
			clean: verificationCode,
			help: h('span', null, ['In ', outLink('https://www.bing.com/webmasters', 'Bing Webmaster Tools'), ', choose "HTML Meta Tag". If you use Google Search Console, Bing can also take your site over from there without a code.'])
		});
	}

	function renderGeneralTab() {
		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'General Settings'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Who is behind this site, the codes of Google and Bing, and the settings of the smaller modules.')
				])
			]),
			h('div', { className: 'vsa-seo-form-grid' }, [
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'About Your Site'),
					siteTypeField(),
					siteNameField(),
					logoField()
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Your Profiles on Other Websites'),
					help('They help Google to see that these profiles and this site belong together. The address or your name ("@name") is enough.'),
					textField('general', 'social_facebook', 'Facebook', { placeholder: 'https://www.facebook.com/your-page' }),
					textField('general', 'social_instagram', 'Instagram', { placeholder: '@your-name' }),
					textField('general', 'social_twitter', 'X (Twitter)', { placeholder: '@your-name' }),
					textField('general', 'social_youtube', 'YouTube', { placeholder: 'https://www.youtube.com/@your-channel' }),
					textField('general', 'social_linkedin', 'LinkedIn', { placeholder: 'https://www.linkedin.com/company/your-company' }),
					textField('general', 'social_other', 'Others', { rows: 2, help: 'One address per line.' })
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Show Google and Bing That This Site Is Yours'),
					help('Their free tools show how your site does in the search results. If your site is already verified there, leave these fields empty.'),
					googleCodeField(),
					bingCodeField(),
					textField('general', 'pinterest_verification', 'Pinterest Code', { clean: verificationCode }),
					textField('general', 'yandex_verification', 'Yandex Code', { clean: verificationCode })
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Breadcrumbs'),
					moduleOffNotice('breadcrumbs', 'The Breadcrumbs module is off.'),
					help('Breadcrumbs show visitors the way to a page. Add the Breadcrumbs block to your template, or put the shortcode [vsa_seo_breadcrumbs] where you want them.'),
					textField('general', 'breadcrumbs_separator', 'Sign Between the Links', { help: 'For example \u203A or / or \u00BB' }),
					textField('general', 'breadcrumbs_home_label', 'Name of the Home Page'),
					textField('general', 'breadcrumbs_prefix', 'Text Before the Links', { help: 'Optional, for example "You are here:"' }),
					checkboxField('general', 'breadcrumbs_show_current', 'Current Page', 'Show the title of the current page at the end.')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Images'),
					moduleOffNotice('image_seo', 'The Image SEO module is off, so these settings have no effect.'),
					help('Alt text describes an image for search engines and for people who cannot see it.'),
					checkboxField('general', 'image_auto_alt', 'Missing Alt Text', 'Add alt text to images that have none.'),
					textField('general', 'image_alt_template', 'Alt Text', { help: 'You can use %title%, %sitename%, %category% and %filename%.' }),
					checkboxField('general', 'image_auto_title', 'Missing Image Titles', 'Add a title to images that have none. Browsers show it when the mouse rests on the image.'),
					textField('general', 'image_title_template', 'Image Title')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Sitemaps, Redirects and 404 Monitor'),
					checkboxField('general', 'sitemap_include_images', 'Images in Sitemaps', 'List the images of your posts in the sitemaps, so that they can appear in the image search.'),
					textField('general', 'sitemap_items_per_page', 'Addresses per Sitemap', { type: 'number', help: '100 to 5000. The default of 1000 suits almost every site.' }),
					checkboxField('general', 'redirect_auto_post_slug', 'Changed Addresses', 'When the address of a published post changes, send visitors from the old address to the new one.'),
					checkboxField('general', 'monitor_404_ignore_assets', 'Missing Files', 'Do not list missing images, styles and scripts in the 404 Monitor.'),
					checkboxField('general', 'monitor_404_ignore_bots', 'Addresses Tried by Bots', 'Do not list addresses that only bots try, such as /wp-login.php, /.env or /webshell. They are no broken links.'),
					textField('general', 'monitor_404_retention_days', 'Keep 404 Entries (Days)', { type: 'number', help: 'Older entries are deleted once a day.' }),
					textField('general', 'monitor_404_max_rows', 'Most 404 Entries', { type: 'number', help: 'Keeps the database small. The oldest entries are deleted first.' })
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'When the Plugin Is Deleted'),
					checkboxField('general', 'delete_data_on_uninstall', 'Remove All Data', 'Also delete all settings, SEO texts, redirects and statistics of this plugin. This cannot be undone.')
				])
			]),
			buildActionBar('general', function () { saveSection('general'); })
		]);
	}

	// The variables that make sense in each kind of title or description.
	const TEMPLATE_VARIABLES = {
		home: ['%sitename%', '%sitedesc%', '%sep%', '%currentyear%'],
		post: ['%title%', '%excerpt%', '%sep%', '%sitename%', '%category%', '%tag%', '%author%', '%date%', '%modified%', '%currentyear%'],
		page: ['%title%', '%excerpt%', '%sep%', '%sitename%', '%author%', '%modified%', '%currentyear%'],
		category: ['%category%', '%excerpt%', '%sep%', '%sitename%', '%currentyear%'],
		tag: ['%tag%', '%excerpt%', '%sep%', '%sitename%', '%currentyear%'],
		author: ['%author%', '%sep%', '%sitename%'],
		search: ['%searchphrase%', '%sep%', '%sitename%'],
		not_found: ['%sep%', '%sitename%']
	};

	/** What a template gives on a real page of this site. */
	function templateExample(key, kind) {
		return window.VsaSeoAnalyzer.resolveVariables(state.titles[key], {
			separator: state.titles.separator,
			variables: cfg.examples[kind]
		});
	}

	function variableButtons(key, kind, isTitle) {
		const id = 'vsa-field-titles-' + key;
		return h('div', { className: 'vsa-seo-var-bar' }, [h('span', { className: 'vsa-seo-help' }, 'Insert:')].concat(
			TEMPLATE_VARIABLES[kind].filter(function (tag) {
				return !isTitle || tag !== '%excerpt%';
			}).map(function (tag) {
				return h('button', {
					type: 'button',
					className: 'vsa-seo-var-btn',
					title: cfg.variables[tag],
					onClick: function () {
						const input = document.getElementById(id);
						const at = input.selectionStart;
						const text = String(state.titles[key] || '');
						state.titles[key] = text.slice(0, at) + tag + text.slice(input.selectionEnd);
						render();
						const updated = document.getElementById(id);
						updated.focus();
						updated.setSelectionRange(at + tag.length, at + tag.length);
					}
				}, tag);
			})
		));
	}

	/** A title or description template with its variables and a live example. options: help, empty (shown for no text) */
	function templateField(key, kind, label, options) {
		const id = 'vsa-field-titles-' + key;
		const opt = options || {};
		const isTitle = key.slice(-6) === '_title';
		const example = h('p', { className: 'vsa-seo-help vsa-seo-example', id: id + '-example', 'aria-live': 'polite' });
		const showExample = function () {
			const text = templateExample(key, kind);
			example.replaceChildren(
				h('strong', null, 'Example: '),
				text || opt.empty || '(empty)'
			);
		};
		showExample();
		const attrs = {
			id: id,
			'aria-describedby': id + '-example',
			onInput: function (e) {
				state.titles[key] = e.target.value;
				showExample();
				updateSaveButtonState('titles');
			}
		};
		return h('div', { className: 'vsa-seo-field' }, [
			h('label', { for: id }, label),
			h('div', null, [
				isTitle
					? h('input', Object.assign(attrs, { type: 'text', value: state.titles[key] || '' }))
					: h('textarea', Object.assign(attrs, { rows: 2 }), state.titles[key] || ''),
				variableButtons(key, kind, isTitle),
				example,
				help(opt.help)
			])
		]);
	}

	/** A page that is the home page can have a text of its own, which goes before the one in the settings. */
	function frontPageNotice(key, what) {
		if (!cfg.frontPage || !cfg.frontPage[key]) {
			return null;
		}
		return h('div', { className: 'notice notice-info inline', style: 'margin:0 0 16px;' }, [
			h('p', null, [
				'Your home page is the page "' + cfg.frontPage.title + '". It has a ' + what + ' of its own, and search engines get that one. ',
				h('a', { href: cfg.frontPage.editUrl }, 'Edit the page')
			])
		]);
	}

	function renderTitlesTab() {
		const separators = ['-', '|', '\u2022', '\u203A', '\u00BB', '/', '\u2014'];

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Titles & Meta'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'These patterns give every page a title and a description for the search results. Words between % signs are filled in for each page. You can also write a text of its own for each post and page in the editor.')
				])
			]),
			moduleOffNotice('titles_meta', 'The module "Titles, Descriptions & Social Sharing" is off, so these settings have no effect.'),
			h('div', { className: 'vsa-seo-form-grid' }, [
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Home Page'),
					h('div', { className: 'vsa-seo-field' }, [
						h('label', null, 'Sign Between Title and Site Name'),
						h('div', { className: 'vsa-seo-sep-group' }, separators.map(function (sep) {
							return h('button', {
								type: 'button',
								className: 'vsa-seo-sep-btn' + (state.titles.separator === sep ? ' is-active' : ''),
								'aria-pressed': String(state.titles.separator === sep),
								onClick: function () {
									state.titles.separator = sep;
									render();
								}
							}, sep);
						}))
					]),
					templateField('home_title', 'home', 'Title of the Home Page'),
					frontPageNotice('hasTitle', 'title'),
					templateField('home_description', 'home', 'Description of the Home Page', {
						empty: '(empty: the home page has no description yet)',
						help: 'One or two sentences about what your site offers and for whom, up to about 155 characters.'
					}),
					frontPageNotice('hasDescription', 'description')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Posts & Pages'),
					templateField('post_title', 'post', 'Post Title'),
					templateField('post_description', 'post', 'Post Description', { help: '%excerpt% is the excerpt of the post, or the beginning of its text.' }),
					checkboxField('titles', 'post_noindex', 'Hide All Posts', 'Keep every post out of the search engines. Leave this off unless you have a reason.'),
					templateField('page_title', 'page', 'Page Title'),
					templateField('page_description', 'page', 'Page Description'),
					checkboxField('titles', 'page_noindex', 'Hide All Pages', 'Keep every page out of the search engines. Leave this off unless you have a reason.'),
					checkboxField('titles', 'utility_noindex', 'Hide Cart, Checkout, Account & Thank-You Pages', 'Recommended: nobody looks for these pages in a search engine. Applies to WooCommerce, and to pages whose address starts with "thanks" or "thank-you".')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Categories, Tags & Other Lists'),
					templateField('category_title', 'category', 'Category Title'),
					templateField('category_description', 'category', 'Category Description', {
						empty: '(empty: the description of the category itself is used)'
					}),
					checkboxField('titles', 'category_noindex', 'Hide Category Pages', 'Keep the lists of your categories out of the search engines.'),
					templateField('tag_title', 'tag', 'Tag Title'),
					templateField('tag_description', 'tag', 'Tag Description', {
						empty: '(empty: the description of the tag itself is used)'
					}),
					checkboxField('titles', 'tag_noindex', 'Hide Tag Pages', 'Recommended: tag pages mostly repeat what your other pages show.'),
					templateField('author_title', 'author', 'Author Title'),
					checkboxField('titles', 'author_noindex', 'Hide Author Pages', 'Recommended if one person writes all posts.'),
					templateField('search_title', 'search', 'Title of the Search Page'),
					templateField('not_found_title', 'not_found', 'Title of the "Not Found" Page')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Shared Links'),
					checkboxField('titles', 'og_enabled', 'Facebook, WhatsApp, LinkedIn', 'Show a title, a text and a picture when someone shares a link to your site.'),
					checkboxField('titles', 'twitter_enabled', 'X (Twitter)', 'Show the same on X.'),
					selectField('titles', 'twitter_card_type', 'Picture on X', [['summary_large_image', 'Large'], ['summary', 'Small']]),
					mediaField('titles', 'default_social_image', 'Default Picture', 'For pages without a picture of their own. Best size: 1200 \u00D7 630 pixels. Leave this empty to use your logo.')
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
		return Number(n || 0).toLocaleString('en');
	}

	/** Shows a time of the server, which is in UTC, in the time zone of the user. */
	function localTime(utc) {
		const date = new Date(String(utc || '').replace(' ', 'T') + 'Z');
		return isNaN(date) ? '' : new Intl.DateTimeFormat('en', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
	}

	function downloadFile(name, text, type) {
		const link = document.createElement('a');
		link.href = URL.createObjectURL(new Blob([text], { type: type }));
		link.download = name;
		link.click();
	}

	/** Lets the user choose a file of a kind such as ".csv" and hands it over. */
	function chooseFile(kind, onFile) {
		const input = document.createElement('input');
		input.type = 'file';
		input.accept = kind;
		input.addEventListener('change', function () { onFile(input.files[0]); });
		input.click();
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
			state.statsReport = { loaded: true, loading: false, data: null, error: err.message };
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

		const settingsCard = !cfg.canManage ? null : h('div', { className: 'vsa-seo-section-card', style: 'margin-top:18px;' }, [
			h('h3', null, 'Statistics Settings'),
			h('div', { className: 'vsa-seo-field' }, [
				h('label', null, 'Module'),
				h('div', null, [
					h('label', { className: 'vsa-seo-check' }, [
						h('input', {
							type: 'checkbox', checked: enabled,
							onChange: function (e) {
								state.statsReport.loaded = false;
								switchModule('statistics', e.target.checked);
							}
						}),
						'Count visits. If you switch this off, the numbers so far are kept.'
					])
				])
			]),
			checkboxField('stats', 'exclude_logged_in', 'Ignore Logged-in Users', 'Do not count your own visits or those of other logged-in users (recommended).'),
			checkboxField('stats', 'respect_dnt', 'Respect "Do Not Track"', 'Skip visitors whose browser sends a Do Not Track signal.'),
			textField('stats', 'retention_days', 'Keep Statistics (Days)', { type: 'number', help: 'Older numbers are deleted automatically. 30 to 1825 days.' }),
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
					cfg.canManage ? h('button', {
						type: 'button', className: 'button button-primary',
						onClick: function () { switchModule('statistics', true); }
					}, 'Switch On Website Statistics') : h('p', null, 'An administrator can switch it on.')
				])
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
				(rep.pages || []).length ? dataTable([['Page', '', true], ['Views', 'width:120px;'], ['Share', 'width:90px;']], rep.pages.map(function (p) {
					const share = s.views ? Math.round((p.hits / s.views) * 1000) / 10 : 0;
					return h('tr', null, [
						h('td', null, [
							h('a', { href: site + p.item, target: '_blank', rel: 'noopener noreferrer' }, p.title || decodePath(p.item)),
							p.title ? h('div', { className: 'vsa-seo-help' }, decodePath(p.item)) : null
						]),
						h('td', null, fmtNum(p.hits)),
						h('td', null, share + '%')
					]);
				})) : h('p', { className: 'vsa-seo-help' }, 'No page views yet in this period. Visits are counted from the moment the module is switched on.')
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
			ui.error = err.message;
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
		let failure = '';
		render();
		try {
			await window.VsaSeoAudit.run(cfg, {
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
			failure = err.message;
		}
		ui.running = false;
		ui.loaded = false;
		ui.loading = false;
		await loadAuditData();
		if (failure) {
			showNotice('The audit stopped after ' + ui.done + ' item(s): ' + failure, true);
		} else {
			showNotice((ui.stop ? 'Audit stopped: ' : 'Audit finished: ') + ui.done + ' item(s) checked.', false);
		}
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
			showNotice(err.message, true);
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
			showNotice(err.message, true);
		}
		ui.busy = false;
		render();
	}

	function renderAuditTab() {
		const ui = state.auditUi;
		const enabled = Boolean(state.modules.auto_audit);
		if (enabled && !ui.loaded && !ui.loading && !ui.running) {
			loadAuditData();
		}
		const header = h('div', { className: 'vsa-seo-panel-header' }, [
			h('div', null, [
				h('h2', null, 'Auto SEO Audit'),
				h('p', { className: 'vsa-seo-panel-desc' }, 'Scores every post and page with the same checks as the editor, and finds images without alt text. Scoring only reads your content. Nothing is edited unless you allow it below.')
			])
		]);

		const settingsCard = h('div', { className: 'vsa-seo-section-card', style: 'margin-top:18px;' }, [
			h('h3', null, 'Audit Settings'),
			h('div', { className: 'vsa-seo-field' }, [
				h('label', null, 'Module'),
				h('div', null, [
					h('label', { className: 'vsa-seo-check' }, [
						h('input', {
							type: 'checkbox', checked: enabled,
							onChange: function (e) {
								ui.loaded = false;
								switchModule('auto_audit', e.target.checked);
							}
						}),
						'Use the Auto SEO Audit. If you switch this off, the scores so far are kept.'
					])
				])
			]),
			h('div', { className: 'vsa-seo-field' }, [h('label', null, 'Check These Content Types'), h('div', null, postTypeBoxes('audit'))]),
			checkboxField('audit', 'include_drafts', 'Include Drafts', 'Also audit drafts, pending and scheduled items, not only published ones.'),
			checkboxField('audit', 'auto_run', 'Score Automatically', 'Fill in missing scores in the background when you open the list of posts or pages, or a post in the editor. Only the score is stored. Your content is not changed.'),
			checkboxField('audit', 'allow_alt_fix', 'Allow Alt Text Fixes', 'Lets you add missing alt text with one click. You can look at the changes before, and undo them after.'),
			checkboxField('audit', 'allow_desc_fix', 'Allow Meta Description Fixes', 'Lets you fill in missing descriptions from the excerpt or the beginning of the text. Descriptions that you have written are never changed.'),
			buildActionBar('audit', function () { saveSection('audit'); })
		]);

		if (!enabled) {
			return h('section', { className: 'vsa-seo-panel' }, [
				header,
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Check all your posts and pages at once'),
					h('p', null, 'The audit gives an SEO score to the posts that you wrote before you had this plugin, and lists images without alt text. It does not change your content. Fixing something is a separate step that you control.'),
					h('button', { type: 'button', className: 'button button-primary', onClick: function () { switchModule('auto_audit', true); } }, 'Switch On Auto SEO Audit')
				])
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
				statsCard('Without a Score', sm.unscored, null, '#b45309', 'Not scored yet'),
				statsCard('With Missing Alt Text', sm.alt_posts, null, '#b91c1c', 'Found by the last audit')
			]));
		}

		const pct = sm && sm.total ? Math.min(100, Math.round((ui.done / (ui.mode === 'all' ? sm.total : Math.max(1, sm.unscored + ui.done))) * 100)) : 0;
		body.push(h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:18px;' }, [
			h('h3', null, 'Run the Audit'),
			h('p', { className: 'vsa-seo-help' }, 'Keep this page open while it runs. Posts are checked a few at a time, so your site stays fast. You can stop at any time and continue later.'),
			h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;margin:10px 0;' }, [
				h('button', { type: 'button', className: 'button button-primary', disabled: ui.running, onClick: function () { startAudit('unscored'); } }, 'Score New Posts' + (sm ? ' (' + fmtNum(sm.unscored) + ')' : '')),
				h('button', { type: 'button', className: 'button button-secondary', disabled: ui.running, onClick: function () { startAudit('all'); } }, 'Score Everything Again'),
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
			sm && sm.scored && !ui.running ? h('p', null, ['Which ones need work? See the lists, sorted by score: '].concat(
				state.audit.post_types.filter(function (type) { return cfg.postTypes[type]; }).map(function (type, i) {
					return h('span', null, [i ? ', ' : '', h('a', { href: cfg.listUrl + '?post_type=' + type + '&orderby=vsa_seo_score&order=asc' }, cfg.postTypes[type])]);
				})
			)) : null,
			h('p', { className: 'vsa-seo-help' }, 'A post without a focus keyword gets a low score, because many checks need one. Choose it in the editor, or use Import & Export to bring over the keywords of your previous SEO plugin.')
		]));

		const canFix = Boolean(state.audit.allow_alt_fix || state.audit.allow_desc_fix);
		const iss = ui.issues;
		if (iss) {
			const ids = iss.items.map(function (r) { return r.id; });
			body.push(h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:18px;' }, [
				h('h3', null, 'Images Without Alt Text'),
				iss.items.length ? null : h('p', { className: 'vsa-seo-help' }, 'No problems found yet. Run the audit to check your images.'),
				iss.items.length ? dataTable([['Post / Page'], ['Missing', 'width:150px;'], ['Action', 'width:220px;']], iss.items.map(function (r) {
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
				})) : null,
				iss.items.length ? h('div', { style: 'margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;' }, [
					h('button', { type: 'button', className: 'button button-secondary', disabled: ui.busy || !canFix, onClick: function () { auditFix(ids, true); } }, 'Preview all on this page'),
					h('button', { type: 'button', className: 'button button-primary', disabled: ui.busy || !canFix, onClick: function () { auditFix(ids, false); } }, 'Fix all on this page'),
					pager(iss, function (to) { ui.issuesPage = to; ui.loaded = false; loadAuditData(); })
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
					h('p', { className: 'vsa-seo-panel-desc' }, 'Shows cards with similar posts below each post, so that visitors read on. If your theme shows related posts already, switch that off first.')
				])
			]),
			h('div', { className: 'vsa-seo-form-grid' }, [
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'What to Show'),
					h('div', { className: 'vsa-seo-field' }, [
						h('label', null, 'Module'),
						h('div', null, [
							h('label', { className: 'vsa-seo-check' }, [
								h('input', {
									type: 'checkbox', checked: enabled,
									onChange: function (e) { switchModule('related_posts', e.target.checked); }
								}),
								'Show related posts.'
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
					checkboxField('related', 'auto_insert', 'Show Automatically', 'Add the cards below the text of every post. If you leave this off, put the shortcode [vsa_seo_related_posts] where you want them.'),
					h('div', { className: 'vsa-seo-field' }, [
						h('label', null, 'Show on'),
						h('div', null, postTypeBoxes('related'))
					])
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Card Layout'),
					textField('related', 'heading', 'Heading', { help: 'Leave empty to hide the heading.' }),
					numberRow('limit', 'Number of Posts', 1, 12),
					numberRow('columns', 'Cards per Row', 1, 4, 'On a computer. Tablets show 2 and phones 1.'),
					numberRow('excerpt_words', 'Length of the Text (Words)', 10, 120),
					textField('related', 'button_label', 'Text on the Button'),
					checkboxField('related', 'show_image', 'Featured Image', 'Show the post image at the top of each card.')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Smart 404 Page'),
					h('p', { className: 'vsa-seo-help' }, 'When visitors open a link that does not exist, show them posts that fit the words in that link, and your latest posts. The message of your theme stays. This needs the Related Posts module.'),
					checkboxField('related', 'smart_404', 'Suggest Posts on 404', 'Show matching posts as cards on the "Page not found" page.'),
					textField('related', 'heading_404', 'Heading', { help: 'Leave empty to hide the heading.' }),
					numberRow('limit_404', 'Number of Posts', 1, 12),
					checkboxField('related', 'search_404', 'Search Box', 'Add a search box above the cards when your theme\'s 404 page has none.')
				])
			]),
			buildActionBar('related', function () { saveSection('related'); })
		]);
	}

	/** Runs a request that is started by a button, shows its message and keeps the buttons switched off meanwhile. */
	async function runAction(endpoint, payload, onDone) {
		if (state.isSaving) {
			return;
		}
		state.isSaving = true;
		render();
		try {
			const res = await apiPost(endpoint, payload);
			if (onDone) {
				onDone(res);
			}
			showNotice(res.message || cfg.i18n.saved, res.success === false);
		} catch (err) {
			showNotice(err.message, true);
		}
		state.isSaving = false;
		render();
	}

	function renderSitemapCard() {
		if (!state.modules.sitemap) {
			return h('div', { className: 'vsa-seo-section-card' }, [
				h('h3', null, 'Your Sitemap'),
				moduleOffNotice('sitemap', 'The XML Sitemaps module is off, so your site has no sitemap of this plugin.')
			]);
		}
		return h('div', { className: 'vsa-seo-section-card' }, [
			h('h3', null, 'Your Sitemap'),
			h('p', null, ['The sitemap lists all your pages and is always up to date. ', outLink(cfg.sitemapIndex, 'Open the sitemap')]),
			h('h4', null, 'Tell Google about it (once)'),
			h('ol', { className: 'vsa-seo-steps' }, [
				h('li', null, [
					'Open ', outLink('https://search.google.com/search-console', 'Google Search Console'), ' and sign in with your Google account. If your site is not there yet, add it as "URL prefix". For "HTML tag", paste the code in ',
					h('button', { type: 'button', className: 'button-link', onClick: function () { openTab('general'); } }, 'General Settings'), '.'
				]),
				h('li', null, 'In the menu on the left, click "Sitemaps".'),
				h('li', null, ['Under "Add a new sitemap", paste this address and click "Submit":', copyBox(cfg.sitemapIndex)])
			]),
			help(['Google may take a few days to read it. ', outLink('https://www.bing.com/webmasters', 'Bing Webmaster Tools'), ' has a page "Sitemaps" as well.']),
			h('details', { className: 'vsa-seo-more' }, [
				h('summary', null, 'More about the sitemaps'),
				h('p', null, [
					'The sitemap also leads to one for ', outLink(cfg.newsSitemap, 'Google News'), ' (posts of the last two days) and one for ', outLink(cfg.videoSitemap, 'videos'),
					', if there is anything to list. You do not have to submit these.'
				]),
				h('p', null, 'If a sitemap shows "Page not found" or an old state, rebuild the sitemaps:'),
				h('button', {
					type: 'button',
					className: 'button button-secondary',
					disabled: state.isSaving,
					onClick: function () { runAction('sitemap/flush', {}); }
				}, 'Rebuild Sitemaps')
			])
		]);
	}

	/** Some hosts answer missing .txt files themselves. Then the key has another address. */
	async function checkKeyFile() {
		const key = state.indexnowKey;
		if (!key || state.indexnowCheckedKey === key) {
			return;
		}
		state.indexnowCheckedKey = key;
		let text = '';
		try {
			text = await (await fetch(cfg.homeUrl + key + '.txt', { credentials: 'omit', cache: 'no-store' })).text();
		} catch (e) { /* The host blocks the file. */ }
		if (text.trim() !== key) {
			state.indexnowBlockedKey = key;
			render();
		}
	}

	function renderIndexNowCard() {
		const intro = h('p', null, 'Bing, Yandex and other search engines can be told at once about new and changed pages. Google does not take part in IndexNow.');
		if (!state.modules.instant_indexing) {
			return h('div', { className: 'vsa-seo-section-card' }, [
				h('h3', null, 'Instant Indexing (IndexNow)'),
				intro,
				moduleOffNotice('instant_indexing', 'The Instant Indexing module is off, so nothing is sent.')
			]);
		}
		checkKeyFile();
		const key = state.indexnowKey;
		const keyUrl = cfg.homeUrl + (state.indexnowBlockedKey === key ? '?vsa_seo_indexnow_key=' + key : key + '.txt');
		const rows = state.indexnowLog.map(function (entry) {
			return h('tr', null, [
				h('td', null, localTime(entry.time)),
				h('td', null, String(entry.count)),
				h('td', null, entry.first),
				h('td', null, entry.message)
			]);
		});

		return h('div', { className: 'vsa-seo-section-card' }, [
			h('h3', null, 'Instant Indexing (IndexNow)'),
			intro,
			h('div', { className: 'vsa-seo-field' }, [
				h('label', { for: 'vsa-chk-general-indexnow_auto_ping' }, 'Automatic'),
				h('label', { className: 'vsa-seo-check' }, [
					h('input', {
						id: 'vsa-chk-general-indexnow_auto_ping',
						type: 'checkbox',
						checked: Boolean(state.general.indexnow_auto_ping),
						onChange: async function (e) {
							await saveOption('general', 'indexnow_auto_ping', e.target.checked);
							render();
						}
					}),
					h('span', null, 'Send the address of a post or page when it is published or changed. (Saved at once.)')
				])
			]),
			h('div', { className: 'vsa-seo-field' }, [
				h('label', { for: 'vsa-indexnow-urls' }, 'Send Addresses Now'),
				h('div', null, [
					h('textarea', {
						id: 'vsa-indexnow-urls',
						rows: 3,
						placeholder: cfg.homeUrl + 'sample-post/',
						onInput: function (e) { state.indexnowUrls = e.target.value; }
					}, state.indexnowUrls),
					help('One address per line, at most 50.'),
					h('button', {
						type: 'button',
						className: 'button button-primary',
						style: 'margin-top:8px;',
						disabled: state.isSaving,
						onClick: function () {
							runAction('indexnow/submit', { urls: state.indexnowUrls }, function (res) {
								if (Array.isArray(res.log)) {
									state.indexnowLog = res.log;
								}
							});
						}
					}, 'Send to IndexNow')
				])
			]),
			h('h4', null, 'Sent So Far'),
			rows.length
				? dataTable([['Time'], ['Addresses'], ['First Address', '', true], ['Answer']], rows)
				: help('Nothing has been sent yet.'),
			h('details', { className: 'vsa-seo-more' }, [
				h('summary', null, 'About the key'),
				h('p', null, ['IndexNow uses this key to check that the addresses come from your site. The plugin made it for you. This address must show the key and nothing else: ', outLink(keyUrl, keyUrl)]),
				h('p', null, 'You only need a new key if somebody misuses this one.'),
				h('button', {
					type: 'button',
					className: 'button button-secondary',
					disabled: state.isSaving,
					onClick: function () {
						runAction('indexnow/regenerate', {}, function (res) { state.indexnowKey = res.key; });
					}
				}, 'Make a New Key')
			])
		]);
	}

	function renderSitemapsTab() {
		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Sitemaps & IndexNow'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Two ways to tell search engines about your pages.')
				])
			]),
			h('div', { className: 'vsa-seo-form-grid' }, [renderSitemapCard(), renderIndexNowCard()])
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
			showNotice(err.message, true);
		} finally {
			importDetectLoading = false;
		}
	}

	const BACKUP_SECTIONS = ['modules', 'general', 'titles', 'related', 'stats', 'audit'];

	/**
	 * Restores settings from a file made by "Download Settings". Unknown entries are ignored.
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
				await storeSection(section, clean);
			}
			showNotice('Settings restored from "' + file.name + '".', false);
		} catch (err) {
			showNotice('The restore stopped before it was complete: ' + err.message, true);
		} finally {
			state.isSaving = false;
			render();
		}
	}

	/** Runs one step of an import in batches and returns the number of imported entries. */
	async function importInBatches(source, step, onProgress) {
		let offset = 0;
		let imported = 0;
		for (;;) {
			const batch = await apiPost('import/batch', { source: source, step: step, offset: offset, batch_size: 50 });
			const next = Number(batch.next_offset || 0);
			imported += Number(batch.imported || 0);
			onProgress(imported, next, Math.max(1, Number(batch.total || 1)));
			if (batch.done || next <= offset) {
				return imported;
			}
			offset = next;
		}
	}

	async function runOneClickImport(source, includeRedirects) {
		const status = { running: true, progress: 5, message: 'Importing the settings\u2026', source: source };
		state.importStatus = status;
		render();

		try {
			await importInBatches(source, 'settings', function () {});
			await refreshSettings();

			const posts = await importInBatches(source, 'posts', function (count, offset, total) {
				status.progress = Math.min(85, 20 + Math.round((offset / total) * 65));
				status.message = 'Importing the SEO texts: ' + fmtNum(Math.min(offset, total)) + ' of ' + fmtNum(total) + ' posts and pages\u2026';
				render();
			});

			let redirects = 0;
			if (includeRedirects) {
				status.message = 'Importing the redirects\u2026';
				render();
				redirects = await importInBatches(source, 'redirects', function () {});
				state.redirectsData.loaded = false;
			}

			state.auditUi.loaded = false;
			status.progress = 100;
			status.message = 'The import from ' + IMPORT_SOURCES[source] + ' is complete: settings, ' + fmtNum(posts) + ' posts and pages' + (includeRedirects ? ' and ' + fmtNum(redirects) + ' redirects' : '') + '.';
		} catch (err) {
			status.message = '';
			showNotice('The import stopped before it was complete: ' + err.message + ' You can start it again.', true);
		}
		status.running = false;
		render();
	}

	const IMPORT_SOURCES = { rank_math: 'Rank Math SEO', yoast: 'Yoast SEO' };

	/** A card for each SEO plugin that left data on this site. */
	function importCards() {
		const found = Object.keys(IMPORT_SOURCES).filter(function (id) {
			return state.importDetect && state.importDetect[id] && state.importDetect[id].available;
		});
		if (!state.importDetect) {
			return [h('p', null, 'Looking for Rank Math and Yoast SEO\u2026')];
		}
		if (!found.length) {
			return [h('p', null, 'No texts or settings of Rank Math or Yoast SEO were found on this site.')];
		}
		return found.map(function (id) {
			const data = state.importDetect[id];
			return h('div', { className: 'vsa-seo-section-card' }, [
				h('h3', null, IMPORT_SOURCES[id]),
				h('p', null, 'Found: settings, the SEO data of ' + fmtNum(data.posts) + ' posts and pages' + (data.redirects ? ', and ' + fmtNum(data.redirects) + ' redirects' : '') + '.'),
				h('button', {
					type: 'button',
					className: 'button button-primary',
					disabled: state.importStatus.running,
					onClick: function () { runOneClickImport(id, id === 'rank_math'); }
				}, 'Import from ' + IMPORT_SOURCES[id])
			]);
		});
	}

	function importProgress() {
		const status = state.importStatus;
		if (!status.message) {
			return null;
		}
		return h('div', { className: 'vsa-seo-section-card is-info', role: 'status' }, [
			h('strong', null, status.message),
			h('div', { className: 'vsa-seo-audit-bar', style: 'margin:8px 0;' }, [
				h('div', { className: 'vsa-seo-audit-bar-fill', style: 'width:' + status.progress + '%' })
			]),
			status.progress === 100 ? h('p', null, [
				'Now deactivate ' + IMPORT_SOURCES[status.source] + ', if it is still active: two SEO plugins write everything twice. ',
				cfg.pluginsUrl ? h('a', { href: cfg.pluginsUrl }, 'Open Plugins') : null
			]) : null
		]);
	}

	/** Shows how a page can look in the search results. */
	function searchPreview() {
		return h('div', { className: 'vsa-seo-preview', id: 'vsa-wizard-preview' }, [
			h('div', { className: 'vsa-seo-preview-url' }, cfg.homeUrl),
			h('div', { className: 'vsa-seo-preview-title' }, templateExample('home_title', 'home')),
			h('div', { className: 'vsa-seo-preview-text' }, templateExample('home_description', 'home') || 'Without a description, Google shows some text from the page here.')
		]);
	}

	/** The description of the home page as plain text. As long as nobody has written one, it follows the tagline. */
	function homeDescriptionField() {
		const id = 'vsa-wizard-description';
		const template = String(state.titles.home_description || '');
		return h('div', { className: 'vsa-seo-field' }, [
			h('label', { for: id }, 'What Your Site Offers'),
			h('div', null, [
				h('textarea', {
					id: id,
					rows: 3,
					placeholder: 'For example: Fresh cakes and pastries, baked every morning. Order online or visit our shop in the city centre.',
					onInput: function (e) {
						state.titles.home_description = e.target.value;
						document.getElementById('vsa-wizard-preview').replaceWith(searchPreview());
					}
				}, template.indexOf('%') === -1 ? template : templateExample('home_description', 'home')),
				help('One or two sentences about what your site offers and for whom, up to about 155 characters. This is how your home page can look in Google:'),
				searchPreview(),
				frontPageNotice('hasDescription', 'description')
			])
		]);
	}

	const WIZARD_STEPS = ['Your Site', 'Old SEO Plugin', 'Search Engines', 'Settings', 'Done'];

	/** Saves the answers and shows another step. The last step counts as the end of the setup. */
	async function goToStep(step) {
		if (state.isSaving) {
			return;
		}
		state.isSaving = true;
		render();
		try {
			for (const section of ['modules', 'general', 'titles']) {
				if (isSectionDirty(section)) {
					await storeSection(section);
				}
			}
			if (step === WIZARD_STEPS.length && !state.wizardDone) {
				await completeWizard();
			}
			state.wizardStep = step;
			banner.hidden = true;
			window.scrollTo({ top: 0 });
		} catch (err) {
			showNotice(err.message, true);
		}
		state.isSaving = false;
		render();
	}

	function renderWizardStep() {
		switch (state.wizardStep) {
			case 1:
				return h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Tell search engines who you are'),
					siteTypeField(),
					siteNameField(),
					logoField(),
					homeDescriptionField()
				]);
			case 2:
				return h('div', { className: 'vsa-seo-form-grid' }, [
					h('p', { style: 'margin:0;' }, 'Have you used Rank Math or Yoast SEO on this site before? Then you can take over your titles, descriptions, keywords and settings. What you have already entered in this plugin stays.')
				].concat(importProgress(), importCards()));
			case 3:
				return h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Help search engines to find your pages'),
					checkboxField('modules', 'sitemap', 'Sitemap', 'Give search engines a list of all my pages (recommended).'),
					h('div', { className: 'vsa-seo-field' }, [
						h('label', { for: 'vsa-wizard-indexnow' }, 'Bing, Yandex and Others'),
						h('label', { className: 'vsa-seo-check' }, [
							h('input', {
								id: 'vsa-wizard-indexnow',
								type: 'checkbox',
								checked: Boolean(state.modules.instant_indexing && state.general.indexnow_auto_ping),
								onChange: function (e) {
									state.modules.instant_indexing = e.target.checked;
									state.general.indexnow_auto_ping = e.target.checked;
								}
							}),
							h('span', null, 'Tell them at once when I publish or change a page. This sends the address of the page to the service IndexNow. Google does not take part in it.')
						])
					]),
					googleCodeField(),
					bingCodeField(),
					help('Both codes are optional, and you can add them later in General Settings.')
				]);
			case 4:
				return h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Settings that suit most sites'),
					checkboxField('titles', 'tag_noindex', 'Tag Pages', 'Hide them from search engines, because they mostly repeat your other pages (recommended).'),
					checkboxField('titles', 'author_noindex', 'Author Pages', 'Hide them from search engines (recommended if one person writes all posts).'),
					checkboxField('general', 'image_auto_alt', 'Images', 'Describe images that have no alt text by the title of the page.'),
					checkboxField('general', 'redirect_auto_post_slug', 'Changed Addresses', 'When I change the address of a post, send visitors from the old address to the new one.'),
					h('h3', null, 'Would you also like to\u2026'),
					checkboxField('modules', 'statistics', 'Website Statistics', '\u2026see how many people visit your site? Counted on your own server, without cookies.'),
					checkboxField('modules', 'auto_audit', 'Auto SEO Audit', '\u2026get an SEO score for the posts and pages that you already have? Your content is not changed.'),
					checkboxField('modules', 'related_posts', 'Related Posts', '\u2026show similar posts below each post? Leave this off if your theme already does.')
				]);
			default:
				return h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Your settings are saved. What to do next:'),
					h('ol', { className: 'vsa-seo-steps' }, [
						h('li', null, [
							h('strong', null, 'Tell Google about your sitemap. '), 'You do this once, and it takes a few minutes. ',
							h('button', { type: 'button', className: 'button-link', onClick: function () { openTab('sitemaps'); } }, 'Show me how')
						]),
						h('li', null, [
							h('strong', null, 'Choose a focus keyword for each post. '),
							'That is the word or phrase that people type into Google to find this post, for example "chocolate cake recipe". You find the field in the editor under "VSA Smart SEO". The score then tells you what to improve.'
						]),
						state.modules.auto_audit ? h('li', null, [
							h('strong', null, 'Score the posts you already have. '),
							h('button', { type: 'button', className: 'button-link', onClick: function () { openTab('audit'); } }, 'Open the Auto SEO Audit')
						]) : null,
						h('li', null, [h('strong', null, 'Do you use a cache plugin? '), 'Clear its cache once, so that visitors and search engines see the changes.'])
					]),
					help('Search engines need time: it can take days or weeks until a change shows in the results.')
				]);
		}
	}

	function renderWizardTab() {
		const last = WIZARD_STEPS.length;
		const step = state.wizardStep;

		if (!state.importDetect) {
			loadImportDetect();
		}
		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Setup Wizard'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Every step is saved when you continue. You can skip any question and change everything later.')
				])
			]),
			h('div', { className: 'vsa-seo-filter-pills', style: 'margin-bottom:18px;' }, WIZARD_STEPS.map(function (label, i) {
				return h('button', {
					type: 'button',
					className: 'vsa-seo-pill' + (step === i + 1 ? ' is-active' : ''),
					'aria-current': step === i + 1 ? 'step' : null,
					disabled: state.isSaving,
					onClick: function () { goToStep(i + 1); }
				}, (i + 1) + '. ' + label);
			})),
			renderWizardStep(),
			h('div', { className: 'vsa-seo-actions-bar' }, [
				step > 1 ? h('button', {
					type: 'button',
					className: 'button button-secondary button-large',
					disabled: state.isSaving,
					onClick: function () { goToStep(step - 1); }
				}, 'Back') : null,
				h('button', {
					type: 'button',
					id: 'vsa-wizard-next',
					className: 'button button-primary button-large',
					disabled: state.isSaving || state.importStatus.running,
					onClick: function () {
						if (step === last) {
							state.wizardStep = 1;
							openTab('dashboard');
						} else {
							goToStep(step + 1);
						}
					}
				}, state.isSaving ? cfg.i18n.saving : (step === last ? 'Go to the Dashboard' : 'Save and Continue'))
			])
		]);
	}

	function renderImportTab() {
		if (!state.importDetect) {
			loadImportDetect();
		}
		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Import & Export'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Take over your work from another SEO plugin, or make a backup of your settings.')
				])
			]),
			h('div', { className: 'vsa-seo-form-grid' }, [
				h('p', { style: 'margin:0;' }, 'The import brings over titles, descriptions, focus keywords, social texts, redirects, the name and logo of your site, your profiles and the codes of Google and Bing. What you have already entered in this plugin stays, so you can run it again at any time.')
			].concat(importProgress(), importCards(), [
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Backup of Your Settings'),
					h('p', null, 'Save the modules and settings to a file, for example to use them on another site. AI keys, user rights and redirects are not in this file.'),
					h('div', { className: 'vsa-seo-button-row' }, [
						h('button', {
							type: 'button',
							className: 'button button-secondary',
							onClick: function () {
								const backup = {};
								BACKUP_SECTIONS.forEach(function (s) { backup[s] = JSON.parse(snapshots[s]); });
								downloadFile('vsa-smart-seo-settings.json', JSON.stringify(backup, null, 2), 'application/json');
							}
						}, 'Download Settings'),
						h('button', {
							type: 'button',
							className: 'button button-secondary',
							disabled: state.isSaving,
							onClick: function () { chooseFile('.json', restoreSettings); }
						}, 'Restore from File')
					])
				])
			]))
		]);
	}

	async function loadRedirects() {
		try {
			const q = 'redirects?page=' + state.redirectsData.page + '&search=' + encodeURIComponent(state.redirectsData.search || '');
			const res = await apiGet(q);
			state.redirectsData = Object.assign(state.redirectsData, res, { loaded: true });
			if (!state.redirectsData.items.length && state.redirectsData.page > 1) {
				// The last entry of the last page was deleted.
				state.redirectsData.page = Math.max(1, Math.min(state.redirectsData.page - 1, Number(res.pages) || 1));
				await loadRedirects();
				return;
			}
			render();
		} catch (err) {
			showNotice(err.message, true);
		}
	}

	async function load404Logs() {
		try {
			const q = '404-logs?page=' + state.logs404Data.page + '&orderby=' + encodeURIComponent(state.logs404Data.orderby) + '&search=' + encodeURIComponent(state.logs404Data.search || '');
			const res = await apiGet(q);
			state.logs404Data = Object.assign(state.logs404Data, res, { loaded: true });
			if (!state.logs404Data.items.length && state.logs404Data.page > 1) {
				// The last entry of the last page was deleted.
				state.logs404Data.page = Math.max(1, Math.min(state.logs404Data.page - 1, Number(res.pages) || 1));
				await load404Logs();
				return;
			}
			const shown = state.logs404Data.items.map(function (item) { return Number(item.id); });
			state.selected404 = state.selected404.filter(function (id) { return shown.indexOf(id) !== -1; });
			render();
		} catch (err) {
			showNotice(err.message, true);
		}
	}

	const REDIRECT_MATCHES = { exact: 'This address only', prefix: 'All addresses that start with it', regex: 'A pattern (for experts)' };
	const REDIRECT_HELP = {
		exact: '',
		prefix: 'For a folder that has moved: /shop/ also sends /shop/shoes/ to the new address. With $1 at the end of the new address, the rest of the old one is kept.',
		regex: 'A regular expression. $1, $2 and so on stand for its groups in the new address.'
	};
	const REDIRECT_TYPES = {
		301: '301 \u2013 Moved for good (usual choice)',
		302: '302 \u2013 Moved for a while',
		307: '307 \u2013 Moved for a while, keeps the data of forms',
		410: '410 \u2013 Deleted, without a new address',
		451: '451 \u2013 Removed for legal reasons'
	};

	/** Runs a request of the redirects or the 404 list and shows its result. */
	async function runAndReport(action) {
		try {
			const res = await action();
			showNotice((res && res.message) || cfg.i18n.saved, false);
		} catch (err) {
			showNotice(err.message, true);
		}
	}

	function redirectSelect(key, label, choices, helpText) {
		const id = 'vsa-redirect-' + key;
		return h('div', { className: 'vsa-seo-field' }, [
			h('label', { for: id }, label),
			h('div', null, [
				h('select', {
					id: id,
					onChange: function (e) {
						state.redirectForm[key] = e.target.value;
						render();
					}
				}, Object.keys(choices).map(function (value) {
					return h('option', { value: value, selected: String(state.redirectForm[key]) === value }, choices[value]);
				})),
				help(helpText)
			])
		]);
	}

	/** The field for the new address of a redirect. form: the object that keeps its value */
	function destinationField(id, form) {
		return h('div', { className: 'vsa-seo-field' }, [
			h('label', { for: id }, 'New Address'),
			h('div', null, [
				h('input', {
					id: id,
					type: 'text',
					inputmode: 'url',
					placeholder: '/new-page/',
					value: form.destination_url,
					onInput: function (e) { form.destination_url = e.target.value; }
				}),
				help('A path such as /new-page/ for a page of this site, or a full address.')
			])
		]);
	}

	function renderRedirectionsTab() {
		if (!state.redirectsData.loaded) {
			state.redirectsData.loaded = true;
			loadRedirects();
		}

		const list = state.redirectsData;
		const form = state.redirectForm;
		const hasTarget = Number(form.status_code) < 400;
		const search = function () { list.page = 1; loadRedirects(); };

		const rows = list.items.length
			? list.items.map(function (r) {
				return h('tr', null, [
					h('td', null, h('code', null, r.source_url)),
					h('td', null, REDIRECT_MATCHES[r.match_type]),
					h('td', null, r.destination_url || '\u2013'),
					h('td', null, String(r.status_code)),
					h('td', null, fmtNum(r.hits)),
					h('td', null, r.status === 'active' ? 'On' : 'Off'),
					h('td', { className: 'vsa-seo-actions-cell' }, h('div', { className: 'vsa-seo-row-actions' }, [
						h('button', {
							type: 'button',
							className: 'button button-secondary button-small',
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
							onClick: function () {
								if (window.confirm('Delete the redirect for "' + r.source_url + '"?')) {
									runAndReport(async function () {
										const res = await apiDelete('redirects/' + r.id);
										loadRedirects();
										return res;
									});
								}
							}
						}, 'Delete')
					]))
				]);
			})
			: [h('tr', null, [h('td', { colSpan: 7 }, list.search ? 'No redirect matches this search.' : 'There are no redirects yet.')])];

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Redirections'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'When a page has moved, send visitors and search engines from its old address to the new one.')
				])
			]),
			moduleOffNotice('redirections', 'The Redirections module is off, so these redirects do not work.'),
			h('div', { className: 'vsa-seo-section-card', style: 'margin-bottom:18px;' }, [
				h('h3', null, form.id ? 'Change the Redirect' : 'Add a Redirect'),
				h('div', { className: 'vsa-seo-field' }, [
					h('label', { for: 'vsa-redirect-source' }, 'Old Address'),
					h('div', null, [
						h('input', {
							id: 'vsa-redirect-source',
							type: 'text',
							placeholder: '/old-page/',
							value: form.source_url,
							onInput: function (e) { form.source_url = e.target.value; }
						}),
						help('The address that no longer works. You can paste the full address.')
					])
				]),
				hasTarget ? destinationField('vsa-redirect-target', form) : null,
				redirectSelect('status_code', 'Type', REDIRECT_TYPES),
				redirectSelect('match_type', 'Applies To', REDIRECT_MATCHES, REDIRECT_HELP[form.match_type]),
				redirectSelect('status', 'Status', { active: 'On', inactive: 'Off (kept, but not used)' }),
				h('div', { className: 'vsa-seo-button-row' }, [
					h('button', {
						type: 'button',
						className: 'button button-primary',
						onClick: function () {
							runAndReport(async function () {
								const res = await apiPost('redirects', form);
								state.redirectForm = Object.assign({}, NEW_REDIRECT);
								loadRedirects();
								return res;
							});
						}
					}, form.id ? 'Save Redirect' : 'Add Redirect'),
					form.id ? h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: function () {
							state.redirectForm = Object.assign({}, NEW_REDIRECT);
							render();
						}
					}, 'Cancel') : null
				])
			]),
			h('div', { className: 'vsa-seo-filter-bar' }, [
				h('div', { className: 'vsa-seo-button-row' }, [
					h('input', {
						type: 'search',
						className: 'vsa-seo-search-input',
						placeholder: 'Search redirects...',
						'aria-label': 'Search redirects',
						id: 'vsa-redirect-search',
						value: list.search,
						onInput: function (e) { list.search = e.target.value; },
						onKeyDown: function (e) { if (e.key === 'Enter') { search(); } }
					}),
					h('button', { type: 'button', className: 'button button-secondary', onClick: search }, 'Search')
				])
			]),
			dataTable([['Old Address', '', true], ['Applies To'], ['New Address', '', true], ['Type'], ['Used'], ['Status'], ['Actions']], rows),
			pager(list, function (to) { list.page = to; loadRedirects(); }),
			h('details', { className: 'vsa-seo-more', open: state.csvImportText ? 'open' : null }, [
				h('summary', null, 'Many redirects at once (CSV file)'),
				h('p', null, 'Download all redirects to a file, for example to change them in a spreadsheet, and read the file in again. Each line has these columns: old address, exact/prefix/regex, new address, type, active/inactive.'),
				h('div', { className: 'vsa-seo-button-row' }, [
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: async function () {
							try {
								downloadFile('vsa-seo-redirects.csv', (await apiGet('redirects/csv')).csv, 'text/csv');
							} catch (err) {
								showNotice(err.message, true);
							}
						}
					}, 'Download CSV'),
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: function () {
							chooseFile('.csv', async function (file) {
								state.csvImportText = await file.text();
								render();
							});
						}
					}, 'Choose File')
				]),
				h('textarea', {
					rows: 4,
					className: 'vsa-seo-csv',
					id: 'vsa-redirect-csv',
					'aria-label': 'Redirects as CSV',
					placeholder: '/old-page/,exact,/new-page/,301,active',
					onInput: function (e) { state.csvImportText = e.target.value; }
				}, state.csvImportText),
				h('button', {
					type: 'button',
					className: 'button button-primary',
					onClick: function () {
						runAndReport(async function () {
							const res = await apiPost('redirects/csv', { csv: state.csvImportText });
							state.csvImportText = '';
							loadRedirects();
							return res;
						});
					}
				}, 'Import These Redirects')
			])
		]);
	}

	function renderMonitor404Tab() {
		if (!state.logs404Data.loaded) {
			state.logs404Data.loaded = true;
			load404Logs();
		}

		const list = state.logs404Data;
		const quick = state.quickRedirect;
		const search = function () { list.page = 1; load404Logs(); };
		const count = state.selected404.length;
		const deleteEntries = function (ids) {
			return runAndReport(async function () {
				const res = await apiDelete('404-logs?id=' + ids.join(','));
				load404Logs();
				return res;
			});
		};

		const rows = list.items.length
			? list.items.map(function (item) {
				const id = Number(item.id);
				return h('tr', null, [
					h('td', null, h('input', {
						type: 'checkbox',
						id: 'vsa-404-' + id,
						'aria-label': 'Select ' + item.url,
						checked: state.selected404.indexOf(id) !== -1,
						onChange: function (e) {
							state.selected404 = e.target.checked ? state.selected404.concat(id) : state.selected404.filter(function (other) { return other !== id; });
							render();
						}
					})),
					h('td', null, h('code', null, item.url)),
					h('td', null, fmtNum(item.hits)),
					h('td', null, localTime(item.last_seen)),
					h('td', null, item.referrer || '\u2013'),
					h('td', { className: 'vsa-seo-actions-cell' }, h('div', { className: 'vsa-seo-row-actions' }, [
						h('button', {
							type: 'button',
							className: 'button button-primary button-small',
							onClick: function () {
								state.quickRedirect = { log_404_id: id, source_url: item.url, destination_url: '' };
								window.scrollTo({ top: 0, behavior: 'smooth' });
								render();
							}
						}, 'Redirect'),
						state.modules.redirections ? h('button', {
							type: 'button',
							className: 'button button-secondary button-small',
							title: 'Tells search engines that this page was deleted for good, so that they stop asking for it.',
							onClick: function () {
								runAndReport(async function () {
									await apiPost('redirects', Object.assign({}, NEW_REDIRECT, { source_url: item.url, status_code: 410, log_404_id: id }));
									state.redirectsData.loaded = false;
									load404Logs();
									return { message: 'Search engines are now told that ' + item.url + ' was deleted for good. To undo this, delete the entry in the Redirections tab.' };
								});
							}
						}, 'Gone (410)') : null,
						h('button', {
							type: 'button',
							className: 'button button-link-delete button-small',
							onClick: function () { deleteEntries([id]); }
						}, 'Delete')
					]))
				]);
			})
			: [h('tr', null, [h('td', { colSpan: 6 }, list.search ? 'No entry matches this search.' : 'Nothing here yet. That is good news: nobody has opened a missing page.')])];

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, '404 Monitor'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Addresses that somebody tried to open but that do not exist. If one of your pages used to be there, or a link has a typing error, press "Redirect". If you deleted the page for good and nothing replaces it, press "Gone (410)". You can ignore the rest: robots often try addresses at random.')
				]),
				list.items.length ? h('button', {
					type: 'button',
					className: 'button button-secondary',
					onClick: function () {
						if (window.confirm('Delete all entries of this list?')) {
							runAndReport(async function () {
								const res = await apiDelete('404-logs');
								load404Logs();
								return res;
							});
						}
					}
				}, 'Clear the List') : null
			]),
			moduleOffNotice('monitor_404', 'The 404 Monitor module is off, so nothing new is added to this list.'),
			quick ? h('div', { className: 'vsa-seo-section-card is-info', style: 'margin-bottom:16px;' }, [
				h('h3', null, 'Where should visitors of ' + quick.source_url + ' go?'),
				moduleOffNotice('redirections', 'The Redirections module is off, so this redirect would not work.'),
				destinationField('vsa-quick-target', quick),
				h('div', { className: 'vsa-seo-button-row' }, [
					h('button', {
						type: 'button',
						className: 'button button-primary',
						onClick: function () {
							runAndReport(async function () {
								const res = await apiPost('redirects', Object.assign({}, NEW_REDIRECT, quick));
								state.quickRedirect = null;
								state.redirectsData.loaded = false;
								load404Logs();
								return res;
							});
						}
					}, 'Create Redirect'),
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						onClick: function () { state.quickRedirect = null; render(); }
					}, 'Cancel')
				])
			]) : null,
			h('div', { className: 'vsa-seo-filter-bar' }, [
				h('div', { className: 'vsa-seo-button-row' }, [
					h('input', {
						type: 'search',
						className: 'vsa-seo-search-input',
						placeholder: 'Search addresses...',
						'aria-label': 'Search addresses',
						id: 'vsa-404-search',
						value: list.search,
						onInput: function (e) { list.search = e.target.value; },
						onKeyDown: function (e) { if (e.key === 'Enter') { search(); } }
					}),
					h('button', { type: 'button', className: 'button button-secondary', onClick: search }, 'Search')
				]),
				h('select', {
					'aria-label': 'Order',
					onChange: function (e) { list.orderby = e.target.value; search(); }
				}, [
					h('option', { value: 'last_seen', selected: list.orderby === 'last_seen' }, 'Latest first'),
					h('option', { value: 'hits', selected: list.orderby === 'hits' }, 'Most visits first')
				])
			]),
			list.items.length ? h('div', { className: 'vsa-seo-button-row vsa-seo-select-bar' }, [
				h('label', null, [
					h('input', {
						type: 'checkbox',
						id: 'vsa-404-all',
						checked: count === list.items.length,
						indeterminate: count > 0 && count < list.items.length,
						onChange: function (e) {
							state.selected404 = e.target.checked ? list.items.map(function (item) { return Number(item.id); }) : [];
							render();
						}
					}),
					'Select all on this page'
				]),
				h('button', {
					type: 'button',
					className: 'button button-secondary',
					disabled: !count,
					onClick: function () {
						if (window.confirm(count === 1 ? 'Delete the selected entry?' : 'Delete the ' + count + ' selected entries?')) {
							deleteEntries(state.selected404);
						}
					}
				}, count ? 'Delete Selected (' + count + ')' : 'Delete Selected')
			]) : null,
			dataTable([['Select'], ['Missing Address', '', true], ['Visits'], ['Last Visit'], ['Came From', '', true], ['Actions']], rows),
			pager(list, function (to) { list.page = to; load404Logs(); })
		]);
	}

	function renderIntegrationsTab() {
		const ai = state.integrations;
		const isGemini = ai.ai_provider !== 'openai';
		const prefix = isGemini ? 'gemini' : 'openai';

		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Content AI'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Suggests titles, descriptions, questions and outlines while you write. It is optional and works with a key of your own from Google Gemini or OpenAI.')
				])
			]),
			moduleOffNotice('content_ai', 'The Content AI module is off, so the editor shows no AI buttons.'),
			h('div', { className: 'vsa-seo-form-grid' }, [
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'Your Key'),
					selectField('integrations', 'ai_provider', 'Provider', [['gemini', 'Google Gemini (has a free plan)'], ['openai', 'OpenAI (paid)']]),
					h('ol', { className: 'vsa-seo-steps' }, [
						h('li', null, isGemini
							? ['Open ', outLink('https://aistudio.google.com/apikey', 'Google AI Studio'), ' and sign in with your Google account.']
							: ['Open ', outLink('https://platform.openai.com/api-keys', 'the keys page of OpenAI'), ' and sign in.']),
						h('li', null, 'Create a key and copy it.'),
						h('li', null, 'Paste it here and press "Save Changes". Then press "Test the Saved Key".')
					]),
					textField('integrations', prefix + '_api_key', 'Key', { type: 'password', help: 'The key is stored on your server and never shown on public pages. To use another one, replace the text in this field.' }),
					textField('integrations', prefix + '_model', 'Model', { help: 'Leave this as it is, unless you know that you want another model. An empty field brings back the recommended one.' }),
					h('button', {
						type: 'button',
						className: 'button button-secondary',
						disabled: state.isSaving || isSectionDirty('integrations'),
						onClick: function () { runAction('ai/test', {}); }
					}, 'Test the Saved Key')
				]),
				h('div', { className: 'vsa-seo-section-card' }, [
					h('h3', null, 'What Is Sent'),
					h('p', null, 'When you press one of the AI buttons in the editor, the title, the focus keyword and the first 800 characters of the post are sent to the provider that you have chosen. Nothing is sent at any other time.')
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
					h('h2', null, 'Role Manager'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Decides what the users of your site may do in this plugin. Administrators can always change the settings.')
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
					}, 'Back to the Defaults')
				]
			)
		]);
	}

	function renderCreditsTab() {
		return h('section', { className: 'vsa-seo-panel' }, [
			h('div', { className: 'vsa-seo-panel-header' }, [
				h('div', null, [
					h('h2', null, 'Credits & Support'),
					h('p', { className: 'vsa-seo-panel-desc' }, 'Every feature is free: there is no paid version, no subscription and no advertising.')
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
					h('p', null, 'An open-source SEO plugin for teachers, bloggers, shops and agencies. It also runs well on shared hosting.'),
					h('ul', { className: 'vsa-seo-credits-list' }, [
						h('li', null, [h('strong', null, 'Developers: '), 'Prof. Dattaraj S. Vidyasagar & Prof. Yash D. Vidyasagar']),
						h('li', null, [h('strong', null, 'Organization: '), 'Vidyasagar Academy']),
						h('li', null, [
							h('strong', null, 'Website: '),
							h('a', { href: 'https://vsa.edu.in/software/', target: '_blank', rel: 'noopener noreferrer' }, 'https://vsa.edu.in/software/')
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
							h('strong', null, 'Questions and Help: '),
							h('a', { href: 'mailto:softinquiry@vsa.edu.in' }, 'softinquiry@vsa.edu.in')
						]),
						h('li', null, [h('strong', null, 'License: '), 'GNU General Public License v3.0 or later (GPLv3+)'])
					])
				])
			])
		]);
	}

	const tabLinks = Array.from(document.querySelectorAll('.vsa-seo-tab'));
	const menuLinks = Array.from(document.querySelectorAll('#toplevel_page_vsa-smart-seo-suite .wp-submenu a'));

	/** Returns the tab that an address leads to. Without a name, it is the first one that the user may open. */
	function tabOfAddress(url) {
		return new URL(url).searchParams.get('tab') || tabLinks[0].getAttribute('data-tab');
	}

	/** Marks the current tab, also in the menu of WordPress. */
	function syncTabLinks() {
		tabLinks.forEach(function (link) {
			const isCurrent = link.getAttribute('data-tab') === state.activeTab;
			link.classList.toggle('is-active', isCurrent);
			if (isCurrent) {
				link.setAttribute('aria-current', 'page');
			} else {
				link.removeAttribute('aria-current');
			}
		});
		menuLinks.forEach(function (link) {
			const isCurrent = tabOfAddress(link.href) === state.activeTab;
			link.classList.toggle('current', isCurrent);
			link.parentNode.classList.toggle('current', isCurrent);
		});
	}

	/** Shows a tab. What the last one reported is no longer of interest, and its changes can touch the site check. */
	function showTab(slug) {
		state.activeTab = slug;
		state.savedModule = '';
		state.siteCheck.stale = true;
		if (banner) {
			banner.hidden = true;
		}
		render();
	}

	function bindTabNavigation() {
		tabLinks.forEach(function (link) {
			link.addEventListener('click', function (e) {
				if (e.ctrlKey || e.metaKey || e.shiftKey) {
					return; // Opens a new tab or window of the browser.
				}
				e.preventDefault();
				window.history.pushState(null, '', link.href);
				showTab(link.getAttribute('data-tab'));
			});
		});

		window.addEventListener('popstate', function () {
			showTab(tabOfAddress(window.location.href));
		});
	}

	const views = {
		dashboard: renderDashboardTab,
		wizard: renderWizardTab,
		general: renderGeneralTab,
		titles: renderTitlesTab,
		statistics: renderStatisticsTab,
		audit: renderAuditTab,
		related: renderRelatedTab,
		sitemaps: renderSitemapsTab,
		redirections: renderRedirectionsTab,
		monitor404: renderMonitor404Tab,
		integrations: renderIntegrationsTab,
		import: renderImportTab,
		roles: renderRolesTab,
		credits: renderCreditsTab
	};
	let isRendering = false;
	let renderAgain = false;

	/**
	 * Draws the current tab. A tab may start to load its data while it is drawn and ask for a new drawing: that one
	 * waits until the first is complete. The field in use keeps the focus and the position of the cursor.
	 */
	function render() {
		if (isRendering) {
			renderAgain = true;
			return;
		}
		const field = root.contains(document.activeElement) ? document.activeElement : null;
		const fieldId = field ? field.id : '';
		const cursor = field && typeof field.selectionStart === 'number' ? [field.selectionStart, field.selectionEnd] : null;

		isRendering = true;
		try {
			syncTabLinks();
			root.replaceChildren((views[state.activeTab] || renderDashboardTab)());
		} finally {
			isRendering = false;
		}

		const again = fieldId ? document.getElementById(fieldId) : null;
		if (again) {
			again.focus({ preventScroll: true });
			if (cursor && typeof again.selectionStart === 'number') {
				again.setSelectionRange(cursor[0], cursor[1]);
			}
		}
		if (renderAgain) {
			renderAgain = false;
			render();
		}
	}

	window.addEventListener('beforeunload', function (e) {
		if (Object.keys(snapshots).some(isSectionDirty)) {
			e.preventDefault();
		}
	});

	bindTabNavigation();
	render();
	if (cfg.canManage) {
		// Look for data of other SEO plugins in the background, so that the Import tab opens at once.
		window.setTimeout(function () {
			if (!state.importDetect) {
				loadImportDetect();
			}
		}, 400);
	}
})();
