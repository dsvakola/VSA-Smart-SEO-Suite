(function (wp) {
	'use strict';

	if (!wp || !wp.plugins || !wp.element || !wp.data || !wp.coreData) {
		return;
	}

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

	const { createElement: el, Fragment, useState, useEffect, useMemo } = wp.element;
	const { registerPlugin } = wp.plugins;
	const editorPkg = wp.editor || wp.editPost;
	const { PluginSidebar, PluginSidebarMoreMenuItem } = editorPkg;
	const { ToggleControl, Button, TextControl, SelectControl } = wp.components;
	const { useSelect, useDispatch, dispatch, select: dataSelect, subscribe } = wp.data;
	const { useEntityProp } = wp.coreData;
	const cfg = window.vsaSeoEditorData || {};
	let autoScored = false;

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

	function safeParseJson(str, fallback) {
		if (!str || typeof str !== 'string') {
			return fallback;
		}
		try {
			const parsed = JSON.parse(str);
			return parsed && typeof parsed === 'object' ? parsed : fallback;
		} catch (e) {
			return fallback;
		}
	}

	function openSeoSidebar() {
		const areaName = 'vsa-smart-seo-suite/vsa-seo-sidebar';
		try {
			const interfaceDispatch = dispatch('core/interface');
			if (interfaceDispatch && typeof interfaceDispatch.enableComplementaryArea === 'function') {
				interfaceDispatch.enableComplementaryArea('core/edit-post', areaName);
				interfaceDispatch.enableComplementaryArea('core', areaName);
			}
		} catch (e) {}
		try {
			const editPostDispatch = dispatch('core/edit-post');
			if (editPostDispatch && typeof editPostDispatch.openGeneralSidebar === 'function') {
				editPostDispatch.openGeneralSidebar(areaName);
			}
		} catch (e2) {}
	}

	function renderToolbarPills(seoScore, status, insightsScore) {
		const headerSettings = document.querySelector('.editor-header__settings, .edit-post-header__settings');
		if (!headerSettings) {
			return;
		}

		let container = headerSettings.querySelector('.vsa-seo-toolbar-badges');
		if (!container) {
			container = document.createElement('div');
			container.className = 'vsa-seo-toolbar-badges';
			headerSettings.insertBefore(container, headerSettings.firstChild);
		}

		container.innerHTML = '';

		const seoBtn = document.createElement('button');
		seoBtn.type = 'button';
		seoBtn.className = 'vsa-seo-score-pill is-' + status;
		seoBtn.title = 'Open VSA Smart SEO Analyzer';
		seoBtn.textContent = 'SEO ' + seoScore + ' / 100';
		seoBtn.addEventListener('click', openSeoSidebar);

		const aiBtn = document.createElement('button');
		aiBtn.type = 'button';
		aiBtn.className = 'vsa-seo-score-pill is-insights';
		aiBtn.title = 'Content Insights Score';
		aiBtn.textContent = 'Insights ' + insightsScore + ' / 100';
		aiBtn.addEventListener('click', openSeoSidebar);

		container.appendChild(seoBtn);
		container.appendChild(aiBtn);
	}

	function VsaSeoSidebarApp() {
		const [activeTab, setActiveTab] = useState('general');
		const [kwDraft, setKwDraft] = useState('');
		const [linkSuggestions, setLinkSuggestions] = useState([]);
		const [loadingLinks, setLoadingLinks] = useState(false);
		const [aiResult, setAiResult] = useState('');
		const [aiLoading, setAiLoading] = useState(false);
		const [openGroups, setOpenGroups] = useState({
			basic: true,
			additional: true,
			titleReadability: false,
			contentReadability: false
		});

		const postSel = useSelect(function (select) {
			const ed = select('core/editor');
			const type = ed.getCurrentPostType();
			const featuredId = ed.getEditedPostAttribute('featured_media');
			let featuredUrl = '';
			if (featuredId) {
				const media = select('core').getMedia(featuredId);
				if (media && media.source_url) {
					featuredUrl = media.source_url;
				}
			}
			return {
				postId: ed.getCurrentPostId() || 0,
				postType: type || 'post',
				postTitle: ed.getEditedPostAttribute('title') || '',
				slug: ed.getEditedPostAttribute('slug') || '',
				dirty: ed.isEditedPostDirty(),
				excerpt: ed.getEditedPostAttribute('excerpt') || '',
				featuredUrl: featuredUrl
			};
		}, []);

		// Serializing every block is expensive, so the content is refreshed only after the writer pauses typing.
		const [liveContent, setLiveContent] = useState('');
		useEffect(function () {
			let timer = null;
			let last = null;
			function refresh() {
				const c = dataSelect('core/editor').getEditedPostContent() || '';
				if (c !== last) {
					last = c;
					setLiveContent(c);
				}
			}
			refresh();
			const unsubscribe = subscribe(function () {
				if (timer) {
					clearTimeout(timer);
				}
				timer = setTimeout(refresh, 600);
			});
			return function () {
				unsubscribe();
				if (timer) {
					clearTimeout(timer);
				}
			};
		}, []);
		const postInfo = useMemo(function () {
			return Object.assign({}, postSel, { content: liveContent });
		}, [postSel, liveContent]);

		const [meta, setMeta] = useEntityProp('postType', postInfo.postType, 'meta');
		const { editPost } = useDispatch('core/editor');

		const safeMeta = meta || {};
		const seoTitle = safeMeta._vsa_seo_title || '';
		const seoDesc = safeMeta._vsa_seo_description || '';
		const isPillar = safeMeta._vsa_seo_pillar_content === '1';
		const canonical = safeMeta._vsa_seo_canonical || '';
		const breadcrumbTitle = safeMeta._vsa_seo_breadcrumb_title || '';

		const keywordsObj = useMemo(function () {
			return Object.assign({ primary: '', secondary: [] }, safeParseJson(safeMeta._vsa_seo_keywords || safeMeta._vsa_seo_focus_keywords, {}));
		}, [safeMeta._vsa_seo_focus_keywords]);

		const robotsObj = useMemo(function () {
			return Object.assign({
				index: true,
				noindex: false,
				nofollow: false,
				noarchive: false,
				noimageindex: false,
				nosnippet: false
			}, safeParseJson(safeMeta._vsa_seo_robots, {}));
		}, [safeMeta._vsa_seo_robots]);

		const advRobotsObj = useMemo(function () {
			return Object.assign({
				max_snippet_enabled: true,
				max_snippet_val: -1,
				max_video_preview_enabled: true,
				max_video_preview_val: -1,
				max_image_preview_enabled: true,
				max_image_preview_val: 'large'
			}, safeParseJson(safeMeta._vsa_seo_advanced_robots, {}));
		}, [safeMeta._vsa_seo_advanced_robots]);

		const socialObj = useMemo(function () {
			return Object.assign({
				og_title: '',
				og_description: '',
				og_image: '',
				twitter_title: '',
				twitter_description: '',
				twitter_image: '',
				twitter_card_type: 'summary_large_image',
				twitter_use_fb: true
			}, safeParseJson(safeMeta._vsa_seo_social, {}));
		}, [safeMeta._vsa_seo_social]);

		const redirectObj = useMemo(function () {
			return Object.assign({
				enabled: false,
				destination_url: '',
				status_code: 301
			}, safeParseJson(safeMeta._vsa_seo_redirect, {}));
		}, [safeMeta._vsa_seo_redirect]);

		const schemaList = useMemo(function () {
			const parsed = safeParseJson(safeMeta._vsa_seo_schema, []);
			return Array.isArray(parsed) ? parsed : [];
		}, [safeMeta._vsa_seo_schema]);

		function updateMetaField(key, value) {
			const patch = {};
			patch[key] = value;
			setMeta(Object.assign({}, safeMeta, patch));
		}

		const isPage = postInfo.postType === 'page';
		const defaultTitleTpl = isPage ? (cfg.pageTitleTemplate || '%title% %sep% %sitename%') : (cfg.postTitleTemplate || '%title% %sep% %sitename%');
		const defaultDescTpl = isPage ? (cfg.pageDescTemplate || '%excerpt%') : (cfg.postDescTemplate || '%excerpt%');

		const analysis = useMemo(function () {
			return window.VsaSeoAnalyzer.analyze({
				primaryKeyword: keywordsObj.primary,
				secondaryKeywords: keywordsObj.secondary,
				isPillar: isPillar,
				seoTitle: seoTitle,
				seoDescription: seoDesc,
				defaultTitleTemplate: defaultTitleTpl,
				defaultDescTemplate: defaultDescTpl,
				slug: postInfo.slug,
				contentHtml: postInfo.content,
				siteUrl: cfg.siteUrl,
				varContext: {
					separator: cfg.separator,
					siteName: cfg.siteName,
					siteDesc: cfg.siteDesc,
					postTitle: postInfo.postTitle,
					content: postInfo.content,
					excerpt: postInfo.excerpt
				}
			});
		}, [keywordsObj, isPillar, seoTitle, seoDesc, defaultTitleTpl, defaultDescTpl, postInfo]);

		// Sync numeric scores back into post meta only when values change.
		useEffect(function () {
			const prevSeo = Number(safeMeta._vsa_seo_score || 0);
			const prevIns = Number(safeMeta._vsa_seo_insights_score || 0);
			// Only sync scores once the post is already being edited, so opening a post never marks it as changed.
			if (postInfo.dirty && (prevSeo !== analysis.seoScore || prevIns !== analysis.insightsScore)) {
				setMeta(Object.assign({}, safeMeta, {
					_vsa_seo_score: analysis.seoScore,
					_vsa_seo_insights_score: analysis.insightsScore
				}));
			}
		}, [analysis.seoScore, analysis.insightsScore, postInfo.dirty]);

		// Fill in the score of a post that has none yet, without marking it as changed.
		useEffect(function () {
			if (autoScored || postInfo.dirty || !postInfo.content || Number(safeMeta._vsa_seo_score || 0) > 0 || !analysis.seoScore) {
				return undefined;
			}
			const timer = setTimeout(function () {
				autoScored = true;
				autoStoreScore(postInfo.postId, analysis.seoScore, analysis.insightsScore);
			}, 3000);
			return function () { clearTimeout(timer); };
		}, [analysis.seoScore, postInfo.content]);

		// Keep dual top-toolbar badges mounted and updated.
		useEffect(function () {
			renderToolbarPills(analysis.seoScore, analysis.status, analysis.insightsScore);
			const observer = new MutationObserver(function () {
				const hdr = document.querySelector('.editor-header__settings, .edit-post-header__settings');
				if (hdr && !hdr.querySelector('.vsa-seo-toolbar-badges')) {
					renderToolbarPills(analysis.seoScore, analysis.status, analysis.insightsScore);
				}
			});
			observer.observe(document.body, { childList: true, subtree: true });
			return function () { observer.disconnect(); };
		}, [analysis.seoScore, analysis.status, analysis.insightsScore]);

		function openSnippetEditor(initialTab) {
			window.VsaSeoPreviewModal.open({
				initialTab: initialTab || 'general',
				title: seoTitle,
				description: seoDesc,
				slug: postInfo.slug,
				social: socialObj,
				featuredImage: postInfo.featuredUrl,
				defaultSocialImage: cfg.defaultSocialImage,
				defaultTitleTemplate: defaultTitleTpl,
				defaultDescTemplate: defaultDescTpl,
				siteUrl: cfg.siteUrl,
				varContext: {
					separator: cfg.separator,
					siteName: cfg.siteName,
					siteDesc: cfg.siteDesc,
					postTitle: postInfo.postTitle,
					content: postInfo.content,
					excerpt: postInfo.excerpt
				},
				onChange: function (updated) {
					setMeta(Object.assign({}, safeMeta, {
						_vsa_seo_title: updated.title,
						_vsa_seo_description: updated.description,
						_vsa_seo_social: JSON.stringify(updated.social)
					}));
					if (updated.slug && updated.slug !== postInfo.slug) {
						editPost({ slug: updated.slug });
					}
				}
			});
		}

		function addKeyword(raw) {
			const clean = String(raw || '').trim();
			if (!clean) {
				return;
			}
			const next = {
				primary: keywordsObj.primary,
				secondary: Array.isArray(keywordsObj.secondary) ? keywordsObj.secondary.slice() : []
			};
			if (!next.primary) {
				next.primary = clean;
			} else if (next.primary !== clean && next.secondary.indexOf(clean) === -1) {
				next.secondary.push(clean);
			}
			updateMetaField('_vsa_seo_focus_keywords', JSON.stringify(next));
			setKwDraft('');
		}

		function removeKeyword(isPrimary, kw) {
			const next = {
				primary: keywordsObj.primary,
				secondary: Array.isArray(keywordsObj.secondary) ? keywordsObj.secondary.slice() : []
			};
			if (isPrimary) {
				next.primary = next.secondary.length > 0 ? next.secondary.shift() : '';
			} else {
				next.secondary = next.secondary.filter(function (item) { return item !== kw; });
			}
			updateMetaField('_vsa_seo_focus_keywords', JSON.stringify(next));
		}

		function renderCheckGroup(groupKey, title, items) {
			const passed = items.filter(function (i) { return i.status === 'pass'; }).length;
			const isOpen = Boolean(openGroups[groupKey]);
			return el('div', { className: 'vsa-seo-check-group' }, [
				el('button', {
					type: 'button',
					className: 'vsa-seo-check-header',
					onClick: function () {
						const next = Object.assign({}, openGroups);
						next[groupKey] = !isOpen;
						setOpenGroups(next);
					}
				}, [
					el('span', null, title),
					el('span', { className: 'vsa-seo-check-count' }, passed + ' / ' + items.length)
				]),
				isOpen ? el('ul', { className: 'vsa-seo-check-list' }, items.map(function (item) {
					return el('li', { key: item.id, className: 'vsa-seo-check-item' }, [
						el('span', { className: 'vsa-seo-dot is-' + item.status }),
						el('span', null, item.text)
					]);
				})) : null
			]);
		}

		function renderGeneralTab() {
			const chips = [];
			if (keywordsObj.primary) {
				chips.push(el('span', { key: 'primary', className: 'vsa-seo-kw-chip is-primary', title: 'Primary Focus Keyword' }, [
					'★ ' + keywordsObj.primary,
					el('button', {
						type: 'button',
						className: 'vsa-seo-kw-remove',
						onClick: function () { removeKeyword(true, keywordsObj.primary); }
					}, '×')
				]));
			}
			(keywordsObj.secondary || []).forEach(function (sk) {
				chips.push(el('span', { key: sk, className: 'vsa-seo-kw-chip' }, [
					sk,
					el('button', {
						type: 'button',
						className: 'vsa-seo-kw-remove',
						onClick: function () { removeKeyword(false, sk); }
					}, '×')
				]));
			});

			return el(Fragment, null, [
				el('div', { className: 'vsa-seo-section' }, [
					el('h4', { className: 'vsa-seo-section-title' }, 'Search Preview'),
					el('div', { className: 'vsa-seo-serp-card' }, [
						el('div', { className: 'vsa-seo-serp-url' }, (cfg.siteUrl || '').replace(/\/$/, '') + '/' + (postInfo.slug || '')),
						el('div', { className: 'vsa-seo-serp-title' }, analysis.resolvedTitle),
						el('div', { className: 'vsa-seo-serp-desc' }, analysis.resolvedDesc || 'Add a meta description...')
					]),
					el(Button, {
						variant: 'primary',
						onClick: function () { openSnippetEditor('general'); }
					}, 'Edit Snippet')
				]),
				el('div', { className: 'vsa-seo-section' }, [
					el('h4', { className: 'vsa-seo-section-title' }, 'Focus Keywords (Unlimited & Free)'),
					el('div', { className: 'vsa-seo-kw-box' }, chips.concat([
						el('input', {
							key: 'input',
							type: 'text',
							className: 'vsa-seo-kw-input',
							placeholder: keywordsObj.primary ? 'Add more keywords...' : 'Primary keyword + Enter',
							value: kwDraft,
							onChange: function (e) { setKwDraft(e.target.value); },
							onKeyDown: function (e) {
								if (e.key === 'Enter' || e.key === ',') {
									e.preventDefault();
									addKeyword(kwDraft);
								}
							},
							onBlur: function () {
								if (kwDraft.trim()) {
									addKeyword(kwDraft);
								}
							}
						})
					])),
					el('div', { style: { marginTop: '10px' } }, [
						el(ToggleControl, {
							label: 'This post is Pillar Content',
							help: 'Pillar posts require deeper coverage (1500+ words).',
							checked: isPillar,
							onChange: function (val) {
								updateMetaField('_vsa_seo_pillar_content', val ? '1' : '');
							}
						})
					]),
					el('div', { className: 'vsa-seo-stats-grid' }, [
						el('div', { className: 'vsa-seo-stat-box' }, [
							el('span', { className: 'vsa-seo-stat-val' }, String(analysis.stats.wordCount)),
							el('span', { className: 'vsa-seo-stat-lbl' }, 'Words')
						]),
						el('div', { className: 'vsa-seo-stat-box' }, [
							el('span', { className: 'vsa-seo-stat-val' }, analysis.stats.density + '%'),
							el('span', { className: 'vsa-seo-stat-lbl' }, 'Density')
						]),
						el('div', { className: 'vsa-seo-stat-box' }, [
							el('span', { className: 'vsa-seo-stat-val' }, analysis.stats.internalLinks + ' / ' + analysis.stats.externalLinks),
							el('span', { className: 'vsa-seo-stat-lbl' }, 'Int / Ext Links')
						])
					])
				]),
				el('div', { className: 'vsa-seo-section' }, [
					renderCheckGroup('basic', 'Basic SEO', analysis.checks.basic),
					renderCheckGroup('additional', 'Additional SEO', analysis.checks.additional),
					renderCheckGroup('titleReadability', 'Title Readability', analysis.checks.titleReadability),
					renderCheckGroup('contentReadability', 'Content Readability', analysis.checks.contentReadability)
				]),
				cfg.restUrl ? el('div', { className: 'vsa-seo-section' }, [
					el('h4', { className: 'vsa-seo-section-title' }, 'Internal Link Suggestions'),
					el(Button, {
						variant: 'secondary',
						isBusy: loadingLinks,
						onClick: function () {
							setLoadingLinks(true);
							fetch(cfg.restUrl + 'links/suggestions?post_id=' + postInfo.postId + '&keyword=' + encodeURIComponent(keywordsObj.primary || ''), {
								headers: { 'X-WP-Nonce': cfg.restNonce }
							})
								.then(function (r) { return r.json(); })
								.then(function (data) {
									setLinkSuggestions(Array.isArray(data.items) ? data.items : []);
								})
								.catch(function () {})
								.finally(function () { setLoadingLinks(false); });
						}
					}, 'Suggest Internal Links'),
					linkSuggestions.length > 0 ? el('ul', { className: 'vsa-seo-check-list', style: { marginTop: '8px', padding: 0 } }, linkSuggestions.map(function (item) {
						return el('li', { key: item.id, className: 'vsa-seo-check-item', style: { justifyContent: 'space-between' } }, [
							el('span', null, item.title),
							el(Button, {
								variant: 'link',
								onClick: function () {
									if (navigator.clipboard) {
										navigator.clipboard.writeText(item.url);
									}
								}
							}, 'Copy URL')
						]);
					})) : null
				]) : null,
				cfg.restUrl ? el('div', { className: 'vsa-seo-section' }, [
					el('h4', { className: 'vsa-seo-section-title' }, 'Content AI Assistant (Optional BYOK)'),
					el('div', { style: { display: 'flex', flexWrap: 'wrap', gap: '6px', marginBottom: '8px' } }, [
						['titles', 'AI Titles'],
						['description', 'AI Meta'],
						['faqs', 'AI FAQs'],
						['outline', 'AI Outline']
					].map(function (pair) {
						return el(Button, {
							key: pair[0],
							variant: 'secondary',
							isSmall: true,
							isBusy: aiLoading,
							onClick: function () {
								setAiLoading(true);
								setAiResult('');
								fetch(cfg.restUrl + 'ai/suggest', {
									method: 'POST',
									headers: {
										'Content-Type': 'application/json',
										'X-WP-Nonce': cfg.restNonce
									},
									body: JSON.stringify({
										task: pair[0],
										title: postInfo.postTitle || '',
										keyword: keywordsObj.primary || '',
										snippet: window.VsaSeoAnalyzer.stripHtml(postInfo.content || '').slice(0, 800)
									})
								})
									.then(function (r) { return r.json(); })
									.then(function (data) {
										setAiResult(data.text || data.message || 'No response.');
									})
									.catch(function () {
										setAiResult('Request failed.');
									})
									.finally(function () { setAiLoading(false); });
							}
						}, pair[1]);
					})),
					aiResult ? el('textarea', {
						rows: 8,
						readOnly: true,
						style: { width: '100%', fontSize: '12px' },
						value: aiResult
					}) : null,
					aiResult ? el('button', {
						type: 'button',
						className: 'components-button is-secondary is-small',
						style: { marginTop: '6px' },
						onClick: function (e) { vsaCopyText(aiResult, e.currentTarget); }
					}, 'Copy as plain text') : null
				]) : null
			]);
		}

		function renderAdvancedTab() {
			if (!cfg.canEditAdvanced) {
				return el('p', null, 'Your user role does not have permission to edit Advanced Robots, Canonical, or Redirect settings.');
			}

			function setRobotFlag(flag, checked) {
				const next = Object.assign({}, robotsObj);
				next[flag] = checked;
				if (flag === 'index' && checked) next.noindex = false;
				if (flag === 'noindex' && checked) next.index = false;
				updateMetaField('_vsa_seo_robots', JSON.stringify(next));
			}

			function setAdvRobot(patch) {
				updateMetaField('_vsa_seo_advanced_robots', JSON.stringify(Object.assign({}, advRobotsObj, patch)));
			}

			function setRedirect(patch) {
				updateMetaField('_vsa_seo_redirect', JSON.stringify(Object.assign({}, redirectObj, patch)));
			}

			return el(Fragment, null, [
				el('div', { className: 'vsa-seo-section' }, [
					el('h4', { className: 'vsa-seo-section-title' }, 'Robots Meta'),
					el('div', { className: 'vsa-seo-robots-grid' }, [
						['index', 'Index', 'Allow search engines to index this post.'],
						['noindex', 'No Index', 'Prevent search engines from indexing this post.'],
						['nofollow', 'Nofollow', 'Tell search engines not to follow links on this page.'],
						['noarchive', 'No Archive', 'Prevent search engines from showing a cached copy.'],
						['noimageindex', 'No Image Index', 'Prevent images on this page from being indexed.'],
						['nosnippet', 'No Snippet', 'Prevent text snippets or video previews in search results.']
					].map(function (pair) {
						return el('label', { key: pair[0], className: 'vsa-seo-checkbox-label' }, [
							el('input', {
								type: 'checkbox',
								checked: Boolean(robotsObj[pair[0]]),
								onChange: function (e) { setRobotFlag(pair[0], e.target.checked); }
							}),
							pair[1],
							el('span', { className: 'vsa-seo-help-tip', title: pair[2] }, '?')
						]);
					}))
				]),
				el('div', { className: 'vsa-seo-section' }, [
					el('h4', { className: 'vsa-seo-section-title' }, 'Advanced Robots Meta'),
					el('div', { className: 'vsa-seo-adv-row' }, [
						el('label', { className: 'vsa-seo-checkbox-label' }, [
							el('input', {
								type: 'checkbox',
								checked: Boolean(advRobotsObj.max_snippet_enabled),
								onChange: function (e) { setAdvRobot({ max_snippet_enabled: e.target.checked }); }
							}),
							'Max Snippet',
							el('span', { className: 'vsa-seo-help-tip', title: 'Maximum text snippet length in characters (-1 for unlimited, 0 for none).' }, '?')
						]),
						el('input', {
							type: 'number',
							value: advRobotsObj.max_snippet_val,
							disabled: !advRobotsObj.max_snippet_enabled,
							onChange: function (e) { setAdvRobot({ max_snippet_val: Number(e.target.value) }); }
						})
					]),
					el('div', { className: 'vsa-seo-adv-row' }, [
						el('label', { className: 'vsa-seo-checkbox-label' }, [
							el('input', {
								type: 'checkbox',
								checked: Boolean(advRobotsObj.max_video_preview_enabled),
								onChange: function (e) { setAdvRobot({ max_video_preview_enabled: e.target.checked }); }
							}),
							'Max Video Preview'
						]),
						el('input', {
							type: 'number',
							value: advRobotsObj.max_video_preview_val,
							disabled: !advRobotsObj.max_video_preview_enabled,
							onChange: function (e) { setAdvRobot({ max_video_preview_val: Number(e.target.value) }); }
						})
					]),
					el('div', { className: 'vsa-seo-adv-row' }, [
						el('label', { className: 'vsa-seo-checkbox-label' }, [
							el('input', {
								type: 'checkbox',
								checked: Boolean(advRobotsObj.max_image_preview_enabled),
								onChange: function (e) { setAdvRobot({ max_image_preview_enabled: e.target.checked }); }
							}),
							'Max Image Preview'
						]),
						el('select', {
							value: advRobotsObj.max_image_preview_val,
							disabled: !advRobotsObj.max_image_preview_enabled,
							onChange: function (e) { setAdvRobot({ max_image_preview_val: e.target.value }); }
						}, [
							el('option', { value: 'large' }, 'Large'),
							el('option', { value: 'standard' }, 'Standard'),
							el('option', { value: 'none' }, 'None')
						])
					])
				]),
				el('div', { className: 'vsa-seo-section' }, [
					el(TextControl, {
						label: 'Canonical URL',
						value: canonical,
						placeholder: (cfg.siteUrl || '') + (postInfo.slug || ''),
						onChange: function (val) { updateMetaField('_vsa_seo_canonical', val); }
					}),
					el(TextControl, {
						label: 'Breadcrumb Title',
						value: breadcrumbTitle,
						placeholder: postInfo.postTitle,
						onChange: function (val) { updateMetaField('_vsa_seo_breadcrumb_title', val); }
					})
				]),
				el('div', { className: 'vsa-seo-section' }, [
					el(ToggleControl, {
						label: 'Redirect',
						help: 'Redirect visitors from this post URL to another destination.',
						checked: Boolean(redirectObj.enabled),
						onChange: function (val) { setRedirect({ enabled: val }); }
					}),
					redirectObj.enabled ? el(Fragment, null, [
						el(SelectControl, {
							label: 'Redirect Type',
							value: String(redirectObj.status_code || 301),
							options: [
								{ label: '301 Permanent Move', value: '301' },
								{ label: '302 Temporary Move', value: '302' },
								{ label: '307 Temporary Redirect', value: '307' }
							],
							onChange: function (val) { setRedirect({ status_code: Number(val) }); }
						}),
						el(TextControl, {
							label: 'Destination URL',
							value: redirectObj.destination_url || '',
							placeholder: 'https://...',
							onChange: function (val) { setRedirect({ destination_url: val }); }
						})
					]) : null
				])
			]);
		}

		function renderSchemaTab() {
			if (!cfg.canEditAdvanced) {
				return el('p', null, 'Your user role does not have permission to edit Schema Markup.');
			}

			function saveSchemaList(nextList) {
				updateMetaField('_vsa_seo_schema', nextList.length ? JSON.stringify(nextList) : '');
			}

			return el('div', { className: 'vsa-seo-section' }, [
				el('h4', { className: 'vsa-seo-section-title' }, 'Schema in Use (Multiple Schemas Free)'),
				el('p', { className: 'vsa-seo-help', style: { marginBottom: '10px' } }, 'Add as many rich schemas as needed for this post (Article + FAQ + Video, etc.).'),
				schemaList.length === 0 ? el('div', { className: 'vsa-seo-serp-card' }, [
					el('strong', null, 'Automatic Default: '),
					postInfo.postType === 'product' ? 'Product (WooCommerce)' : (isPage ? 'WebPage' : 'Article (BlogPosting)')
				]) : schemaList.map(function (entry, idx) {
					const label = entry.type === 'Custom' && entry.customJson && entry.customJson['@type']
						? 'Custom (' + entry.customJson['@type'] + ')'
						: entry.type;
					return el('div', { key: idx, className: 'vsa-seo-schema-use-card' }, [
						el('strong', null, label),
						el('div', { className: 'vsa-seo-schema-use-actions' }, [
							el(Button, {
								variant: 'secondary',
								isSmall: true,
								onClick: function () {
									window.VsaSeoSchemaModal.open({
										entry: entry,
										onSave: function (updated) {
											const next = schemaList.slice();
											next[idx] = updated;
											saveSchemaList(next);
										}
									});
								}
							}, 'Edit'),
							el(Button, {
								variant: 'tertiary',
								isDestructive: true,
								isSmall: true,
								onClick: function () {
									const next = schemaList.filter(function (_, i) { return i !== idx; });
									saveSchemaList(next);
								}
							}, 'Delete')
						])
					]);
				}),
				el('div', { style: { marginTop: '10px' } }, [
					el(Button, {
						variant: 'primary',
						onClick: function () {
							window.VsaSeoSchemaModal.open({
								onSave: function (created) {
									const next = schemaList.slice();
									next.push(created);
									saveSchemaList(next);
								}
							});
						}
					}, 'Schema Generator')
				])
			]);
		}

		function renderSocialTab() {
			return el('div', { className: 'vsa-seo-section' }, [
				el('h4', { className: 'vsa-seo-section-title' }, 'Social Media Preview'),
				el('p', null, 'Preview and customize how this post looks when shared on Facebook and X (Twitter).'),
				el(Button, {
					variant: 'primary',
					onClick: function () { openSnippetEditor('social'); }
				}, 'Edit Social Preview')
			]);
		}

		const tabs = [
			{ id: 'general', label: 'General' },
			{ id: 'advanced', label: 'Advanced' },
			{ id: 'schema', label: 'Schema' },
			{ id: 'social', label: 'Social' }
		];

		return el(Fragment, null, [
			el(PluginSidebarMoreMenuItem, { target: 'vsa-seo-sidebar' }, 'VSA Smart SEO'),
			el(PluginSidebar, {
				name: 'vsa-seo-sidebar',
				title: 'VSA Smart SEO (' + analysis.seoScore + '/100)'
			}, [
				el('div', { className: 'vsa-seo-editor-tabs' }, tabs.map(function (t) {
					return el('button', {
						key: t.id,
						type: 'button',
						className: 'vsa-seo-editor-tab' + (activeTab === t.id ? ' is-active' : ''),
						onClick: function () { setActiveTab(t.id); }
					}, t.label);
				})),
				el('div', { className: 'vsa-seo-sidebar-body' },
					activeTab === 'general' ? renderGeneralTab()
					: (activeTab === 'advanced' ? renderAdvancedTab()
						: (activeTab === 'schema' ? renderSchemaTab() : renderSocialTab()))
				)
			])
		]);
	}

	registerPlugin('vsa-smart-seo-suite', {
		icon: 'chart-line',
		render: VsaSeoSidebarApp
	});
})(window.wp);
