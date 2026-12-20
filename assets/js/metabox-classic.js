(function (window) {
	'use strict';

	const cfg = window.vsaSeoClassicData || {};

	// When "Score Automatically" is on, store the score of an unscored post as soon as it is opened.
	function autoStoreScore(postId, score, insights) {
		if (!cfg.autoScore || !postId || !score) {
			return;
		}
		fetch(cfg.restUrl + 'audit/score-post', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.restNonce },
			body: JSON.stringify({ id: postId, score: score, insights: insights })
		}).catch(function () {});
	}
	const root = document.getElementById('vsa-seo-classic-root');
	if (!root || !window.VsaSeoAnalyzer) {
		return;
	}

	const initialMeta = cfg.meta || {};
	const state = {
		activeTab: 'general',
		kwDraft: '',
		title: initialMeta.title || '',
		description: initialMeta.description || '',
		focus_keywords: Object.assign({ primary: '', secondary: [] }, initialMeta.focus_keywords || {}),
		pillar_content: Boolean(initialMeta.pillar_content),
		canonical: initialMeta.canonical || '',
		breadcrumb_title: initialMeta.breadcrumb_title || '',
		robots: Object.assign({
			index: true,
			noindex: false,
			nofollow: false,
			noarchive: false,
			noimageindex: false,
			nosnippet: false
		}, initialMeta.robots || {}),
		advanced_robots: Object.assign({
			max_snippet_enabled: true,
			max_snippet_val: -1,
			max_video_preview_enabled: true,
			max_video_preview_val: -1,
			max_image_preview_enabled: true,
			max_image_preview_val: 'large'
		}, initialMeta.advanced_robots || {}),
		social: Object.assign({
			og_title: '',
			og_description: '',
			og_image: '',
			twitter_title: '',
			twitter_description: '',
			twitter_image: '',
			twitter_card_type: 'summary_large_image',
			twitter_use_fb: true
		}, initialMeta.social || {}),
		redirect: Object.assign({
			enabled: false,
			destination_url: '',
			status_code: 301
		}, initialMeta.redirect || {}),
		schema: Array.isArray(initialMeta.schema) ? initialMeta.schema : [],
		linkSuggestions: [],
		aiResult: ''
	};

	function vsaCopyText(text, btn) {
		const done = function () {
			const old = btn.textContent;
			btn.textContent = 'Copied!';
			window.setTimeout(function () { btn.textContent = old; }, 1500);
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done, function () {});
			return;
		}
		const ta = document.createElement('textarea');
		ta.value = text;
		document.body.appendChild(ta);
		ta.select();
		try { document.execCommand('copy'); done(); } catch (e) { /* ignore */ }
		document.body.removeChild(ta);
	}

	function el(tag, attrs, children) {
		const node = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (k) {
				const v = attrs[k];
				if (k === 'className') {
					node.className = v;
				} else if (k === 'checked' || k === 'disabled' || k === 'selected') {
					node[k] = Boolean(v);
				} else if (k.indexOf('on') === 0 && typeof v === 'function') {
					node.addEventListener(k.slice(2).toLowerCase(), v);
				} else if (v !== null && v !== undefined) {
					node.setAttribute(k, String(v));
				}
			});
		}
		if (Array.isArray(children)) {
			children.forEach(function (c) {
				if (c === null || c === undefined || c === false) return;
				if (typeof c === 'string' || typeof c === 'number') {
					node.appendChild(document.createTextNode(String(c)));
				} else {
					node.appendChild(c);
				}
			});
		} else if (typeof children === 'string' || typeof children === 'number') {
			node.appendChild(document.createTextNode(String(children)));
		} else if (children instanceof Node) {
			node.appendChild(children);
		}
		return node;
	}

	function getClassicEditorValues() {
		const titleEl = document.getElementById('title');
		const contentEl = document.getElementById('content');
		const slugEl = document.getElementById('post_name') || document.getElementById('editable-post-name');

		let contentHtml = contentEl ? contentEl.value : '';
		if (window.tinymce && window.tinymce.get('content') && !window.tinymce.get('content').isHidden()) {
			contentHtml = window.tinymce.get('content').getContent();
		}

		return {
			postTitle: titleEl ? titleEl.value : '',
			contentHtml: contentHtml,
			slug: slugEl ? (slugEl.value || slugEl.textContent || '') : ''
		};
	}

	function syncHiddenInputs(analysis) {
		const map = {
			'vsa-seo-input-title': state.title,
			'vsa-seo-input-description': state.description,
			'vsa-seo-input-keywords': JSON.stringify(state.focus_keywords),
			'vsa-seo-input-pillar': state.pillar_content ? '1' : '',
			'vsa-seo-input-canonical': state.canonical,
			'vsa-seo-input-breadcrumb': state.breadcrumb_title,
			'vsa-seo-input-robots': JSON.stringify(state.robots),
			'vsa-seo-input-adv-robots': JSON.stringify(state.advanced_robots),
			'vsa-seo-input-social': JSON.stringify(state.social),
			'vsa-seo-input-redirect': JSON.stringify(state.redirect),
			'vsa-seo-input-schema': state.schema.length ? JSON.stringify(state.schema) : '',
			'vsa-seo-input-score': String(analysis.seoScore),
			'vsa-seo-input-insights': String(analysis.insightsScore)
		};
		Object.keys(map).forEach(function (id) {
			const input = document.getElementById(id);
			if (input) {
				input.value = map[id];
			}
		});
	}

	function runAnalysis() {
		const editor = getClassicEditorValues();
		const isPage = cfg.postType === 'page';
		const defaultTitleTpl = isPage ? (cfg.pageTitleTemplate || '%title% %sep% %sitename%') : (cfg.postTitleTemplate || '%title% %sep% %sitename%');
		const defaultDescTpl = isPage ? (cfg.pageDescTemplate || '%excerpt%') : (cfg.postDescTemplate || '%excerpt%');

		return window.VsaSeoAnalyzer.analyze({
			primaryKeyword: state.focus_keywords.primary,
			secondaryKeywords: state.focus_keywords.secondary,
			isPillar: state.pillar_content,
			seoTitle: state.title,
			seoDescription: state.description,
			defaultTitleTemplate: defaultTitleTpl,
			defaultDescTemplate: defaultDescTpl,
			slug: editor.slug,
			contentHtml: editor.contentHtml,
			siteUrl: cfg.siteUrl,
			varContext: {
				separator: cfg.separator,
				siteName: cfg.siteName,
				siteDesc: cfg.siteDesc,
				postTitle: editor.postTitle,
				content: editor.contentHtml
			}
		});
	}

	function openSnippetModal(initialTab) {
		const editor = getClassicEditorValues();
		const isPage = cfg.postType === 'page';
		const defaultTitleTpl = isPage ? (cfg.pageTitleTemplate || '%title% %sep% %sitename%') : (cfg.postTitleTemplate || '%title% %sep% %sitename%');
		const defaultDescTpl = isPage ? (cfg.pageDescTemplate || '%excerpt%') : (cfg.postDescTemplate || '%excerpt%');

		window.VsaSeoPreviewModal.open({
			initialTab: initialTab || 'general',
			title: state.title,
			description: state.description,
			slug: editor.slug,
			social: state.social,
			featuredImage: cfg.featuredImage,
			defaultSocialImage: cfg.defaultSocialImage,
			defaultTitleTemplate: defaultTitleTpl,
			defaultDescTemplate: defaultDescTpl,
			siteUrl: cfg.siteUrl,
			varContext: {
				separator: cfg.separator,
				siteName: cfg.siteName,
				siteDesc: cfg.siteDesc,
				postTitle: editor.postTitle,
				content: editor.contentHtml
			},
			onChange: function (updated) {
				state.title = updated.title;
				state.description = updated.description;
				state.social = Object.assign({}, updated.social);
				render();
			}
		});
	}

	function addKeyword(raw) {
		const clean = String(raw || '').trim();
		if (!clean) return;
		if (!state.focus_keywords.primary) {
			state.focus_keywords.primary = clean;
		} else if (state.focus_keywords.primary !== clean && state.focus_keywords.secondary.indexOf(clean) === -1) {
			state.focus_keywords.secondary.push(clean);
		}
		state.kwDraft = '';
		render();
	}

	function renderCheckList(title, items) {
		const passed = items.filter(function (i) { return i.status === 'pass'; }).length;
		return el('div', { className: 'vsa-seo-check-group' }, [
			el('div', { className: 'vsa-seo-check-header' }, [
				el('span', null, title),
				el('span', { className: 'vsa-seo-check-count' }, passed + ' / ' + items.length)
			]),
			el('ul', { className: 'vsa-seo-check-list' }, items.map(function (item) {
				return el('li', { className: 'vsa-seo-check-item' }, [
					el('span', { className: 'vsa-seo-dot is-' + item.status }),
					el('span', null, item.text)
				]);
			}))
		]);
	}

	function render() {
		const analysis = runAnalysis();
		syncHiddenInputs(analysis);
		const editor = getClassicEditorValues();

		root.innerHTML = '';

		const header = el('div', { className: 'vsa-seo-classic-header' }, [
			el('strong', null, 'Live On-Page SEO & Readability'),
			el('div', { className: 'vsa-seo-toolbar-badges' }, [
				el('span', { className: 'vsa-seo-score-pill is-' + analysis.status }, 'SEO ' + analysis.seoScore + ' / 100'),
				el('span', { className: 'vsa-seo-score-pill is-insights' }, 'Insights ' + analysis.insightsScore + ' / 100')
			])
		]);

		const tabs = el('div', { className: 'vsa-seo-editor-tabs' }, [
			['general', 'General'],
			['advanced', 'Advanced'],
			['schema', 'Schema'],
			['social', 'Social']
		].map(function (pair) {
			return el('button', {
				type: 'button',
				className: 'vsa-seo-editor-tab' + (state.activeTab === pair[0] ? ' is-active' : ''),
				onClick: function () { state.activeTab = pair[0]; render(); }
			}, pair[1]);
		}));

		const body = el('div', { className: 'vsa-seo-sidebar-body' });

		if (state.activeTab === 'general') {
			const chips = [];
			if (state.focus_keywords.primary) {
				chips.push(el('span', { className: 'vsa-seo-kw-chip is-primary' }, [
					'★ ' + state.focus_keywords.primary,
					el('button', {
						type: 'button',
						className: 'vsa-seo-kw-remove',
						onClick: function () {
							state.focus_keywords.primary = state.focus_keywords.secondary.length > 0 ? state.focus_keywords.secondary.shift() : '';
							render();
						}
					}, '×')
				]));
			}
			state.focus_keywords.secondary.forEach(function (sk) {
				chips.push(el('span', { className: 'vsa-seo-kw-chip' }, [
					sk,
					el('button', {
						type: 'button',
						className: 'vsa-seo-kw-remove',
						onClick: function () {
							state.focus_keywords.secondary = state.focus_keywords.secondary.filter(function (x) { return x !== sk; });
							render();
						}
					}, '×')
				]));
			});

			body.appendChild(el('div', { className: 'vsa-seo-classic-grid' }, [
				el('div', null, [
					el('h4', { className: 'vsa-seo-section-title' }, 'Search Snippet Preview'),
					el('div', { className: 'vsa-seo-serp-card' }, [
						el('div', { className: 'vsa-seo-serp-url' }, (cfg.siteUrl || '').replace(/\/$/, '') + '/' + (editor.slug || '')),
						el('div', { className: 'vsa-seo-serp-title' }, analysis.resolvedTitle),
						el('div', { className: 'vsa-seo-serp-desc' }, analysis.resolvedDesc || 'Add a meta description...')
					]),
					el('button', {
						type: 'button',
						className: 'button button-primary',
						onClick: function () { openSnippetModal('general'); }
					}, 'Edit Snippet'),
					el('h4', { className: 'vsa-seo-section-title', style: 'margin-top:16px;' }, 'Focus Keywords (Unlimited & Free)'),
					el('div', { className: 'vsa-seo-kw-box' }, chips.concat([
						el('input', {
							type: 'text',
							className: 'vsa-seo-kw-input',
							placeholder: state.focus_keywords.primary ? 'Add keyword + Enter' : 'Primary keyword + Enter',
							value: state.kwDraft,
							onInput: function (e) { state.kwDraft = e.target.value; },
							onKeyDown: function (e) {
								if (e.key === 'Enter' || e.key === ',') {
									e.preventDefault();
									addKeyword(state.kwDraft);
								}
							}
						})
					])),
					el('label', { className: 'vsa-seo-checkbox-label', style: 'margin-top:10px;' }, [
						el('input', {
							type: 'checkbox',
							checked: state.pillar_content,
							onChange: function (e) { state.pillar_content = e.target.checked; render(); }
						}),
						'This post is Pillar Content (1500+ word benchmark)'
					]),
					cfg.restUrl ? el('div', { style: 'margin-top:14px;' }, [
						el('h4', { className: 'vsa-seo-section-title' }, 'Internal Link Suggestions'),
						el('button', {
							type: 'button',
							className: 'button button-secondary',
							onClick: function () {
								fetch(cfg.restUrl + 'links/suggestions?post_id=' + (cfg.postId || 0) + '&keyword=' + encodeURIComponent(state.focus_keywords.primary || ''), {
									headers: { 'X-WP-Nonce': cfg.restNonce }
								})
									.then(function (r) { return r.json(); })
									.then(function (data) {
										state.linkSuggestions = Array.isArray(data.items) ? data.items : [];
										render();
									})
									.catch(function () {});
							}
						}, 'Suggest Internal Links'),
						state.linkSuggestions.length ? el('ul', { className: 'vsa-seo-check-list', style: 'margin-top:8px;border:1px solid #e2e8f0;border-radius:6px;' }, state.linkSuggestions.map(function (item) {
							return el('li', { className: 'vsa-seo-check-item', style: 'justify-content:space-between;' }, [
								el('span', null, item.title),
								el('button', {
									type: 'button',
									className: 'button button-link',
									onClick: function () {
										if (navigator.clipboard) navigator.clipboard.writeText(item.url);
									}
								}, 'Copy URL')
							]);
						})) : null
					]) : null,
					cfg.restUrl ? el('div', { style: 'margin-top:14px;' }, [
						el('h4', { className: 'vsa-seo-section-title' }, 'Content AI Assistant (Optional BYOK)'),
						el('div', { style: 'display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px;' }, [
							['titles', 'AI Titles'],
							['description', 'AI Meta'],
							['faqs', 'AI FAQs'],
							['outline', 'AI Outline']
						].map(function (pair) {
							return el('button', {
								type: 'button',
								className: 'button button-secondary button-small',
								onClick: function () {
									const ed = getClassicEditorValues();
									state.aiResult = 'Generating...';
									render();
									fetch(cfg.restUrl + 'ai/suggest', {
										method: 'POST',
										headers: {
											'Content-Type': 'application/json',
											'X-WP-Nonce': cfg.restNonce
										},
										body: JSON.stringify({
											task: pair[0],
											title: ed.postTitle || '',
											keyword: state.focus_keywords.primary || '',
											snippet: window.VsaSeoAnalyzer.stripHtml(ed.contentHtml || '').slice(0, 800)
										})
									})
										.then(function (r) { return r.json(); })
										.then(function (data) {
											state.aiResult = data.text || data.message || 'No response.';
											render();
										})
										.catch(function () {
											state.aiResult = 'Request failed.';
											render();
										});
								}
							}, pair[1]);
						})),
						state.aiResult ? el('textarea', {
							rows: 8,
							readOnly: true,
							style: 'width:100%;font-size:12px;'
						}, state.aiResult) : null,
						state.aiResult ? el('button', {
							type: 'button',
							className: 'button button-small',
							style: 'margin-top:6px;',
							onClick: function (e) { vsaCopyText(state.aiResult, e.currentTarget); }
						}, 'Copy as plain text') : null
					]) : null
				]),
				el('div', null, [
					renderCheckList('Basic SEO', analysis.checks.basic),
					renderCheckList('Additional SEO', analysis.checks.additional),
					renderCheckList('Title Readability', analysis.checks.titleReadability),
					renderCheckList('Content Readability', analysis.checks.contentReadability)
				])
			]));
		} else if (state.activeTab === 'advanced') {
			if (!cfg.canEditAdvanced) {
				body.appendChild(el('p', null, 'Your role does not have permission to edit advanced robots or redirect settings.'));
			} else {
				body.appendChild(el('div', { className: 'vsa-seo-classic-grid' }, [
					el('div', null, [
						el('h4', { className: 'vsa-seo-section-title' }, 'Robots Meta'),
						el('div', { className: 'vsa-seo-robots-grid' }, [
							['index', 'Index', 'Allow search engines to index this post.'],
							['noindex', 'No Index', 'Prevent search engines from indexing this post.'],
							['nofollow', 'Nofollow', 'Tell search engines not to follow links on this page.'],
							['noarchive', 'No Archive', 'Prevent search engines from showing a cached copy.'],
							['noimageindex', 'No Image Index', 'Prevent images on this page from being indexed.'],
							['nosnippet', 'No Snippet', 'Prevent text snippets or video previews in search results.']
						].map(function (pair) {
							return el('label', { className: 'vsa-seo-checkbox-label' }, [
								el('input', {
									type: 'checkbox',
									checked: Boolean(state.robots[pair[0]]),
									onChange: function (e) {
										state.robots[pair[0]] = e.target.checked;
										if (pair[0] === 'index' && e.target.checked) state.robots.noindex = false;
										if (pair[0] === 'noindex' && e.target.checked) state.robots.index = false;
										render();
									}
								}),
								pair[1],
								el('span', { className: 'vsa-seo-help-tip', title: pair[2] }, '?')
							]);
						})),
						el('h4', { className: 'vsa-seo-section-title', style: 'margin-top:16px;' }, 'Advanced Robots Meta'),
						el('div', { className: 'vsa-seo-adv-row' }, [
							el('label', { className: 'vsa-seo-checkbox-label' }, [
								el('input', {
									type: 'checkbox',
									checked: Boolean(state.advanced_robots.max_snippet_enabled),
									onChange: function (e) { state.advanced_robots.max_snippet_enabled = e.target.checked; render(); }
								}),
								'Max Snippet'
							]),
							el('input', {
								type: 'number',
								value: state.advanced_robots.max_snippet_val,
								onInput: function (e) { state.advanced_robots.max_snippet_val = Number(e.target.value); syncHiddenInputs(analysis); }
							})
						]),
						el('div', { className: 'vsa-seo-adv-row' }, [
							el('label', { className: 'vsa-seo-checkbox-label' }, [
								el('input', {
									type: 'checkbox',
									checked: Boolean(state.advanced_robots.max_video_preview_enabled),
									onChange: function (e) { state.advanced_robots.max_video_preview_enabled = e.target.checked; render(); }
								}),
								'Max Video Preview'
							]),
							el('input', {
								type: 'number',
								value: state.advanced_robots.max_video_preview_val,
								onInput: function (e) { state.advanced_robots.max_video_preview_val = Number(e.target.value); syncHiddenInputs(analysis); }
							})
						]),
						el('div', { className: 'vsa-seo-adv-row' }, [
							el('label', { className: 'vsa-seo-checkbox-label' }, [
								el('input', {
									type: 'checkbox',
									checked: Boolean(state.advanced_robots.max_image_preview_enabled),
									onChange: function (e) { state.advanced_robots.max_image_preview_enabled = e.target.checked; render(); }
								}),
								'Max Image Preview'
							]),
							el('select', {
								onChange: function (e) { state.advanced_robots.max_image_preview_val = e.target.value; syncHiddenInputs(analysis); }
							}, [
								el('option', { value: 'large', selected: state.advanced_robots.max_image_preview_val === 'large' }, 'Large'),
								el('option', { value: 'standard', selected: state.advanced_robots.max_image_preview_val === 'standard' }, 'Standard'),
								el('option', { value: 'none', selected: state.advanced_robots.max_image_preview_val === 'none' }, 'None')
							])
						])
					]),
					el('div', null, [
						el('div', { className: 'vsa-seo-field-stack' }, [
							el('label', null, 'Canonical URL'),
							el('input', {
								type: 'url',
								value: state.canonical,
								onInput: function (e) { state.canonical = e.target.value; syncHiddenInputs(analysis); }
							})
						]),
						el('div', { className: 'vsa-seo-field-stack' }, [
							el('label', null, 'Breadcrumb Title'),
							el('input', {
								type: 'text',
								value: state.breadcrumb_title,
								onInput: function (e) { state.breadcrumb_title = e.target.value; syncHiddenInputs(analysis); }
							})
						]),
						el('div', { className: 'vsa-seo-field-stack' }, [
							el('label', { className: 'vsa-seo-checkbox-label' }, [
								el('input', {
									type: 'checkbox',
									checked: Boolean(state.redirect.enabled),
									onChange: function (e) { state.redirect.enabled = e.target.checked; render(); }
								}),
								'Enable Per-Post Redirect'
							])
						]),
						state.redirect.enabled ? el('div', null, [
							el('div', { className: 'vsa-seo-field-stack' }, [
								el('label', null, 'Redirect Type'),
								el('select', {
									onChange: function (e) { state.redirect.status_code = Number(e.target.value); syncHiddenInputs(analysis); }
								}, [
									el('option', { value: '301', selected: Number(state.redirect.status_code) === 301 }, '301 Permanent Move'),
									el('option', { value: '302', selected: Number(state.redirect.status_code) === 302 }, '302 Temporary Move'),
									el('option', { value: '307', selected: Number(state.redirect.status_code) === 307 }, '307 Temporary Redirect')
								])
							]),
							el('div', { className: 'vsa-seo-field-stack' }, [
								el('label', null, 'Destination URL'),
								el('input', {
									type: 'url',
									value: state.redirect.destination_url || '',
									placeholder: 'https://...',
									onInput: function (e) { state.redirect.destination_url = e.target.value; syncHiddenInputs(analysis); }
								})
							])
						]) : null
					])
				]));
			}
		} else if (state.activeTab === 'schema') {
			if (!cfg.canEditAdvanced) {
				body.appendChild(el('p', null, 'Your role does not have permission to edit Schema Markup.'));
			} else {
				const listNodes = state.schema.length === 0
					? [el('div', { className: 'vsa-seo-serp-card' }, [
						el('strong', null, 'Automatic Default: '),
						cfg.postType === 'product' ? 'Product (WooCommerce)' : (cfg.postType === 'page' ? 'WebPage' : 'Article (BlogPosting)')
					])]
					: state.schema.map(function (entry, idx) {
						const label = entry.type === 'Custom' && entry.customJson && entry.customJson['@type']
							? 'Custom (' + entry.customJson['@type'] + ')'
							: entry.type;
						return el('div', { className: 'vsa-seo-schema-use-card' }, [
							el('strong', null, label),
							el('div', { className: 'vsa-seo-schema-use-actions' }, [
								el('button', {
									type: 'button',
									className: 'button button-secondary button-small',
									onClick: function () {
										window.VsaSeoSchemaModal.open({
											entry: entry,
											onSave: function (updated) {
												state.schema[idx] = updated;
												render();
											}
										});
									}
								}, 'Edit'),
								el('button', {
									type: 'button',
									className: 'button button-link-delete button-small',
									onClick: function () {
										state.schema.splice(idx, 1);
										render();
									}
								}, 'Delete')
							])
						]);
					});

				body.appendChild(el('div', null, [
					el('h4', { className: 'vsa-seo-section-title' }, 'Schema in Use (Multiple Schemas Free)'),
					el('p', { className: 'vsa-seo-help', style: 'margin-bottom:10px;' }, 'Add as many rich schemas as needed for this post (Article + FAQ + Video, etc.).')
				].concat(listNodes).concat([
					el('button', {
						type: 'button',
						className: 'button button-primary',
						style: 'margin-top:8px;',
						onClick: function () {
							window.VsaSeoSchemaModal.open({
								onSave: function (created) {
									state.schema.push(created);
									render();
								}
							});
						}
					}, 'Schema Generator')
				])));
			}
		} else {
			body.appendChild(el('div', null, [
				el('p', null, 'Preview and customize how this post appears on Facebook and X (Twitter).'),
				el('button', {
					type: 'button',
					className: 'button button-primary',
					onClick: function () { openSnippetModal('social'); }
				}, 'Edit Social Preview')
			]));
		}

		root.appendChild(header);
		root.appendChild(tabs);
		root.appendChild(body);
	}

	// Re-analysing on every keystroke is wasteful; wait until the writer pauses.
	let renderTimer = null;
	function scheduleRender() {
		if (renderTimer) {
			window.clearTimeout(renderTimer);
		}
		renderTimer = window.setTimeout(render, 500);
	}

	const titleInput = document.getElementById('title');
	const contentInput = document.getElementById('content');
	if (titleInput) titleInput.addEventListener('input', scheduleRender);
	if (contentInput) contentInput.addEventListener('input', scheduleRender);

	if (window.jQuery) {
		window.jQuery(document).on('tinymce-editor-init', function (evt, editor) {
			if (editor && editor.id === 'content') {
				editor.on('keyup change', scheduleRender);
			}
		});
	}

	render();

	if (!Number(cfg.storedScore || 0)) {
		window.setTimeout(function () {
			const a = runAnalysis();
			autoStoreScore(cfg.postId, a.seoScore, a.insightsScore);
		}, 3000);
	}
})(window);
