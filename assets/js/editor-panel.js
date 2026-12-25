/**
 * The panel with the SEO settings of a post. The sidebar of the block editor and the box of the classic editor show
 * the same one.
 */
(function (window) {
	'use strict';

	const { createElement, useState } = window.wp.element;
	const { copyText } = window.VsaSeoCommon;
	const editor = window.VsaSeoEditor;
	const { TEXT } = editor;
	const cfg = window.vsaSeoEditorData;

	const TABS = [['general', 'General'], ['advanced', 'Advanced'], ['schema', 'Schema'], ['social', 'Social']];

	// Children may be lists. Their items are passed on one by one, so React asks for no "key" on fixed parts.
	function el(type, props) {
		const children = Array.prototype.slice.call(arguments, 2);
		return createElement.apply(null, [type, props].concat(...children));
	}

	// Like useState, but the value is still there after the sidebar was closed and opened again.
	const kept = {};
	function useKept(name, initial) {
		const [value, setValue] = useState(name in kept ? kept[name] : initial);
		return [value, function (next) {
			kept[name] = next;
			setValue(next);
		}];
	}

	/* Parts --------------------------------------------------------------------------------------- */

	function help(text) {
		return el('p', { className: 'vsa-seo-help' }, text);
	}

	function button(label, onClick, props) {
		return el('button', Object.assign({ type: 'button', className: 'button', onClick: onClick }, props), label);
	}

	function section(title, children, className) {
		return el('div', { className: 'vsa-seo-section ' + (className || '') }, [title ? el('h3', { className: 'vsa-seo-section-title' }, title) : null].concat(children));
	}

	/** A label, the control below it and a hint. */
	function field(label, control, hint) {
		return el('div', { className: 'vsa-seo-field-stack' }, el('label', null, [el('span', null, label), control]), hint ? help(hint) : null);
	}

	function textField(label, value, onChange, props, hint) {
		return field(label, el('input', Object.assign({ type: 'text', value: value, onChange: function (e) { onChange(e.target.value); } }, props)), hint);
	}

	function checkbox(label, isChecked, onChange) {
		return el('label', { className: 'vsa-seo-checkbox-label' }, el('input', { type: 'checkbox', checked: Boolean(isChecked), onChange: function (e) { onChange(e.target.checked); } }), label);
	}

	function options(names) {
		return Object.keys(names).map(function (value) { return el('option', { key: value, value: value }, names[value]); });
	}

	/* General ------------------------------------------------------------------------------------- */

	function Keywords(props) {
		const [draft, setDraft] = useKept('draft', '');
		const all = [props.keywords.primary].concat(props.keywords.secondary).filter(Boolean);

		function store(list) {
			props.onChange(editor.listKeywords(list));
		}

		function addDraft() {
			if (draft.trim()) {
				store(all.concat(draft.split(',')));
			}
			setDraft('');
		}

		return el('div', { className: 'vsa-seo-kw-box' }, all.map(function (keyword, index) {
			return el('span', { key: keyword, className: 'vsa-seo-kw-chip' + (index ? '' : ' is-primary') }, [
				index
					? el('button', { type: 'button', className: 'vsa-seo-kw-name', title: TEXT.keywordMakeMain, onClick: function () { store([keyword].concat(all)); } }, keyword)
					: el('span', { title: TEXT.keywordMain }, '\u2605 ' + keyword),
				el('button', { type: 'button', className: 'vsa-seo-kw-remove', 'aria-label': 'Remove ' + keyword, onClick: function () { store(all.filter(function (other) { return other !== keyword; })); } }, '\u00d7')
			]);
		}), el('input', {
			type: 'text',
			className: 'vsa-seo-kw-input',
			'aria-label': TEXT.keywordTitle,
			placeholder: all.length ? TEXT.keywordNext : TEXT.keywordFirst,
			value: draft,
			onChange: function (e) { setDraft(e.target.value); },
			onKeyDown: function (e) {
				if (e.key === 'Enter' || e.key === ',') {
					e.preventDefault();
					addDraft();
				}
			},
			onBlur: addDraft // A keyword typed without Enter counts too.
		}));
	}

	function CheckGroup(props) {
		const [isOpen, setOpen] = useKept('open-' + props.id, props.isOpen);
		const passed = props.items.filter(function (item) { return item.status === 'pass'; }).length;
		return el('div', { className: 'vsa-seo-check-group' }, [
			el('button', { type: 'button', className: 'vsa-seo-check-header', 'aria-expanded': isOpen, onClick: function () { setOpen(!isOpen); } }, [
				el('span', null, props.title),
				el('span', { className: 'vsa-seo-check-count', title: passed + ' of ' + props.items.length + ' are good' }, passed + ' / ' + props.items.length)
			]),
			isOpen ? el('ul', { className: 'vsa-seo-check-list' }, props.items.map(function (item) {
				const status = editor.STATUS_NAMES[item.status];
				return el('li', { key: item.id, className: 'vsa-seo-check-item' }, [
					el('span', { className: 'vsa-seo-dot is-' + item.status, title: status }, el('span', { className: 'screen-reader-text' }, status + ':')),
					el('span', null, item.text)
				]);
			})) : null
		]);
	}

	function Links(props) {
		const [found, setFound] = useKept('links', { items: [], message: '' });
		const [isBusy, setBusy] = useState(false);

		async function search() {
			setBusy(true);
			setFound(await editor.findLinks(props.readPost(), props.keyword));
			setBusy(false);
		}

		return section(TEXT.linksTitle, [
			help(TEXT.linksHelp),
			button(TEXT.linksButton, search, { disabled: isBusy }),
			found.message ? el('p', { role: 'status' }, found.message) : null,
			found.items.length ? el('ul', { className: 'vsa-seo-link-list' }, found.items.map(function (item) {
				return el('li', { key: item.id }, [
					el('span', null, item.title),
					button('Copy Address', function (e) { copyText(item.url, e.currentTarget); }, { className: 'button-link' })
				]);
			})) : null,
			found.items.length ? help(TEXT.linksUse) : null
		]);
	}

	function ContentAi(props) {
		const [answer, setAnswer] = useKept('ai', { text: '', message: '' });
		const [isBusy, setBusy] = useState(false);

		async function ask(task) {
			setBusy(true);
			setAnswer(await editor.askAi(task, props.readPost(), props.keyword));
			setBusy(false);
		}

		return section(TEXT.aiTitle, [
			help(editor.aiHelp()),
			el('div', { className: 'vsa-seo-button-row' }, editor.AI_TASKS.map(function (task) {
				return button(task[1], function () { ask(task[0]); }, { key: task[0], disabled: isBusy });
			})),
			isBusy ? el('p', { role: 'status' }, 'Please wait...') : null,
			!isBusy && answer.message ? el('p', { role: 'status' }, answer.message) : null,
			!isBusy && answer.text ? el('div', null, [
				el('textarea', { rows: 8, readOnly: true, 'aria-label': 'Suggestions', value: answer.text }),
				button('Copy', function (e) { copyText(answer.text, e.currentTarget); })
			]) : null
		]);
	}

	function GeneralTab(props) {
		const { post, values, analysis, change } = props;
		const keywords = values.focus_keywords;
		return el('div', { className: 'vsa-seo-general' }, [
			section('Search Preview', [
				el('div', { className: 'vsa-seo-serp-card' }, [
					el('div', { className: 'vsa-seo-serp-url' }, editor.pageUrl(post.slug)),
					el('div', { className: 'vsa-seo-serp-title' }, analysis.resolvedTitle),
					el('div', { className: 'vsa-seo-serp-desc' }, analysis.resolvedDesc || TEXT.noDescription)
				]),
				button(TEXT.editSearch, function () { props.openPreview('search'); }, { className: 'button button-primary' })
			]),
			section(TEXT.keywordTitle, [
				help(TEXT.keywordHelp),
				el(Keywords, { keywords: keywords, onChange: function (next) { change({ focus_keywords: next }); } }),
				checkbox(TEXT.pillar, values.pillar_content, function (isPillar) { change({ pillar_content: isPillar }); }),
				help(TEXT.pillarHelp)
			]),
			section('Checks', [
				editor.CHECK_GROUPS.map(function (group, index) {
					return el(CheckGroup, { key: group[0], id: group[0], title: group[1], items: analysis.checks[group[0]], isOpen: props.isWide || index < 2 });
				}),
				el('div', { className: 'vsa-seo-stats-grid' }, editor.getFigures(analysis.stats).map(function (figure) {
					return el('div', { key: figure[1], className: 'vsa-seo-stat-box' }, [
						el('span', { className: 'vsa-seo-stat-val' }, figure[0]),
						el('span', { className: 'vsa-seo-stat-lbl' }, figure[1])
					]);
				})),
				el('details', { className: 'vsa-seo-details' }, [el('summary', null, TEXT.scoresTitle), help(TEXT.scoreHelp), help(TEXT.insightsHelp)])
			].flat(), 'vsa-seo-checks'),
			cfg.canSuggestLinks ? el(Links, { readPost: props.readPost, keyword: keywords.primary }) : null,
			cfg.canUseAi ? el(ContentAi, { readPost: props.readPost, keyword: keywords.primary }) : null
		]);
	}

	/* Advanced ------------------------------------------------------------------------------------ */

	/** Further rules for search engines. They are folded up unless one of them was changed. */
	function Rules(props) {
		const { robots, advanced, change } = props;
		const [isOpen] = useState(editor.hasSpecialRules(robots, advanced));

		function changeAdvanced(key, value) {
			const patch = {};
			patch[key] = value;
			change({ advanced_robots: Object.assign({}, advanced, patch) });
		}

		return el('details', { className: 'vsa-seo-details', open: isOpen }, [
			el('summary', null, TEXT.robotsMore),
			editor.ROBOTS_RULES.map(function (rule) {
				return el('div', { key: rule[0] }, checkbox(rule[1], robots[rule[0]], function (isOn) { props.changeRobots(rule[0], isOn); }));
			}),
			editor.ROBOTS_LIMITS.map(function (limit) {
				const isOn = Boolean(advanced[limit.key + '_enabled']);
				const value = advanced[limit.key + '_val'];
				const store = function (e) { changeAdvanced(limit.key + '_val', limit.options ? e.target.value : Number(e.target.value)); };
				return el('div', { key: limit.key, className: 'vsa-seo-adv-row' }, [
					checkbox(limit.label, isOn, function (next) { changeAdvanced(limit.key + '_enabled', next); }),
					limit.options
						? el('select', { 'aria-label': limit.label, value: value, disabled: !isOn, onChange: store }, options(limit.options))
						: el('input', { 'aria-label': limit.label, type: 'number', min: -1, value: value, disabled: !isOn, onChange: store })
				]);
			})
		].flat());
	}

	function AdvancedTab(props) {
		const { post, values, change } = props;
		const { robots, redirect } = values;
		if (!cfg.canEditAdvanced) {
			return help(TEXT.noAdvanced);
		}

		function changeRobots(rule, isOn) {
			const next = Object.assign({}, robots);
			next[rule] = isOn;
			next.index = !next.noindex;
			change({ robots: next });
		}

		function changeRedirect(patch) {
			change({ redirect: Object.assign({}, redirect, patch) });
		}

		return el('div', { className: 'vsa-seo-columns' }, [
			section(TEXT.robotsTitle, [
				field(TEXT.robotsShow, el('select', { value: robots.noindex ? 'no' : 'yes', onChange: function (e) { changeRobots('noindex', e.target.value === 'no'); } }, options({ yes: 'Yes', no: 'No, hide it' })), robots.noindex ? TEXT.robotsHidden : ''),
				el(Rules, { robots: robots, advanced: values.advanced_robots, change: change, changeRobots: changeRobots })
			]),
			section('Addresses and Titles', [
				textField(TEXT.canonical, values.canonical, function (text) { change({ canonical: text }); }, { inputMode: 'url', placeholder: editor.pageUrl(post.slug) }, TEXT.canonicalHelp),
				textField(TEXT.breadcrumb, values.breadcrumb_title, function (text) { change({ breadcrumb_title: text }); }, { placeholder: post.title }, TEXT.breadcrumbHelp),
				checkbox(TEXT.redirect, redirect.enabled, function (isOn) { changeRedirect({ enabled: isOn }); }),
				help(TEXT.redirectHelp),
				redirect.enabled ? textField(TEXT.redirectTo, redirect.destination_url, function (text) { changeRedirect({ destination_url: text }); }, { inputMode: 'url', placeholder: 'https://... or /page-of-this-site/' }) : null,
				redirect.enabled ? field('Kind of move', el('select', { value: String(redirect.status_code), onChange: function (e) { changeRedirect({ status_code: Number(e.target.value) }); } }, options(editor.REDIRECT_TYPES))) : null
			])
		]);
	}

	/* Schema and social --------------------------------------------------------------------------- */

	function SchemaTab(props) {
		const entries = props.values.schema;
		const automatic = window.VsaSeoSchemaModal.defaultLabel(cfg.postType, entries);

		function openForm(index) {
			window.VsaSeoSchemaModal.open({
				entry: entries[index],
				postType: cfg.postType,
				onSave: function (entry) {
					const next = entries.slice();
					next[index] = entry;
					props.change({ schema: next });
				}
			});
		}

		if (!cfg.canEditAdvanced || !cfg.hasSchema) {
			return help(cfg.hasSchema ? TEXT.noAdvanced : TEXT.schemaOff);
		}
		return section(TEXT.schemaTitle, [
			help(TEXT.schemaHelp),
			automatic ? el('p', null, 'Added automatically: ', el('strong', null, automatic)) : null,
			automatic ? help(TEXT.schemaEnough) : null,
			entries.map(function (entry, index) {
				return el('div', { key: index, className: 'vsa-seo-schema-use-card' }, [
					el('strong', null, editor.schemaName(entry)),
					el('div', { className: 'vsa-seo-schema-use-actions' }, [
						button('Edit', function () { openForm(index); }, { className: 'button button-small' }),
						button('Remove', function () { props.change({ schema: entries.filter(function (other) { return other !== entry; }) }); }, { className: 'button-link button-link-delete' })
					])
				]);
			}),
			button(TEXT.schemaAdd, function () { openForm(entries.length); }, { className: 'button button-primary' })
		].flat());
	}

	function SocialTab(props) {
		return section(TEXT.socialTitle, [
			help(TEXT.socialHelp),
			button(TEXT.socialButton, function () { props.openPreview('social'); }, { className: 'button button-primary' })
		]);
	}

	/* The panel ----------------------------------------------------------------------------------- */

	const CONTENTS = { general: GeneralTab, advanced: AdvancedTab, schema: SchemaTab, social: SocialTab };

	/**
	 * props: post (what the writer typed), values (settings), analysis (result of the checks), change(patch) to store
	 * new settings or a new slug, readPost() for the latest state of the post, isWide for a box below the text.
	 */
	function Panel(props) {
		const [tab, setTab] = useKept('tab', 'general');
		const notes = editor.getNotes(props.values.robots, props.values.redirect);

		function openPreview(name) {
			window.VsaSeoPreview.open({ tab: name, post: props.readPost(), values: props.values, onChange: props.change });
		}

		return el('div', { className: 'vsa-seo-panel' + (props.isWide ? ' is-wide' : '') }, [
			el('div', { className: 'vsa-seo-editor-tabs' }, TABS.map(function (item) {
				const isActive = item[0] === tab;
				return el('button', { key: item[0], type: 'button', className: 'vsa-seo-editor-tab' + (isActive ? ' is-active' : ''), 'aria-pressed': isActive, onClick: function () { setTab(item[0]); } }, item[1]);
			})),
			el('div', { className: 'vsa-seo-sidebar-body' }, [
				notes.map(function (note) {
					return el('div', { key: note.text, className: 'vsa-seo-note' }, note.text, note.isOwn && tab !== 'advanced' && cfg.canEditAdvanced ? button(TEXT.change, function () { setTab('advanced'); }, { className: 'button-link' }) : null);
				}),
				el(CONTENTS[tab], Object.assign({}, props, { openPreview: openPreview }))
			].flat())
		]);
	}

	window.VsaSeoPanel = { Panel: Panel, el: el };
})(window);
