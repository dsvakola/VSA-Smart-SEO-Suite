/**
 * Shows the SEO panel as a sidebar of the block editor and the scores in its toolbar.
 */
(function (wp) {
	'use strict';

	const { Fragment, useEffect, useMemo, useRef, useState } = wp.element;
	const { dispatch, select: readStore, subscribe, useDispatch, useSelect } = wp.data;
	// These parts moved from "editPost" to "editor" in WordPress 6.6.
	const { PluginSidebar, PluginSidebarMoreMenuItem } = wp.editor.PluginSidebar ? wp.editor : wp.editPost;
	const { decodeSlug } = window.VsaSeoAnalyzer;
	const { TEXT, analyzePost, fillValues, scoreText, storeScore } = window.VsaSeoEditor;
	const { Panel, el } = window.VsaSeoPanel;
	const createNode = window.VsaSeoCommon.el;
	const cfg = window.vsaSeoEditorData;

	/* Settings in the post meta ------------------------------------------------------------------- */

	function parse(text) {
		try { return JSON.parse(text) || {}; } catch (e) { return {}; }
	}

	function readValues(meta) {
		const raw = {};
		['title', 'description', 'canonical', 'breadcrumb_title', 'pillar_content'].forEach(function (name) { raw[name] = meta['_vsa_seo_' + name]; });
		['focus_keywords', 'robots', 'advanced_robots', 'social', 'redirect', 'schema'].forEach(function (name) { raw[name] = parse(meta['_vsa_seo_' + name]); });
		return fillValues(raw);
	}

	/** A setting as it is stored. The default is not stored, so that a change in "Titles & Meta" still reaches the post. */
	function toMeta(name, value) {
		if (typeof value === 'string') {
			return value;
		}
		if (typeof value === 'boolean') {
			return value ? '1' : '';
		}
		const isDefault = name === 'robots' && Object.keys(cfg.defaultRobots).every(function (rule) { return Boolean(value[rule]) === Boolean(cfg.defaultRobots[rule]); });
		return isDefault || (Array.isArray(value) && !value.length) ? '' : JSON.stringify(value);
	}

	/* What the writer typed ------------------------------------------------------------------------ */

	function readContent() {
		return readStore('core/editor').getEditedPostContent() || '';
	}

	/** The text of the post. Putting all blocks together takes time, so this waits for a pause in the typing. */
	function useContent() {
		const [content, setContent] = useState(readContent);
		useEffect(function () {
			let timer = null;
			const unsubscribe = subscribe(function () {
				clearTimeout(timer);
				timer = setTimeout(function () { setContent(readContent()); }, 600);
			});
			return function () {
				unsubscribe();
				clearTimeout(timer);
			};
		}, []);
		return content;
	}

	function usePost() {
		const content = useContent();
		const fields = useSelect(function (select) {
			const read = select('core/editor').getEditedPostAttribute;
			const image = read('featured_media') ? select('core').getMedia(read('featured_media')) : null;
			return {
				id: select('core/editor').getCurrentPostId() || 0,
				title: read('title') || '',
				slug: decodeSlug(select('core/editor').getEditedPostSlug()),
				excerpt: read('excerpt') || '',
				isProtected: Boolean(read('password')),
				featuredImage: (image && image.source_url) || ''
			};
		}, []);
		return useMemo(function () { return Object.assign({ content: content, canEditSlug: true }, fields); }, [fields, content]);
	}

	/* Scores -------------------------------------------------------------------------------------- */

	function openSidebar() {
		dispatch('core/edit-post').openGeneralSidebar('vsa-smart-seo-suite/vsa-seo-sidebar');
	}

	/** Shows the two scores at the top of the editor and puts them back when the editor draws its toolbar again. */
	function useToolbarScores(analysis) {
		useEffect(function () {
			const pills = createNode('div', { className: 'vsa-seo-toolbar-badges' }, [
				createNode('button', { type: 'button', className: 'vsa-seo-score-pill is-' + analysis.status, title: TEXT.scoreTip, onClick: openSidebar }, scoreText(analysis)),
				createNode('button', { type: 'button', className: 'vsa-seo-score-pill is-insights', title: TEXT.insightsTip, onClick: openSidebar }, scoreText(analysis, true))
			]);
			function place() {
				const toolbar = document.querySelector('.editor-header__settings, .edit-post-header__settings');
				if (toolbar && !toolbar.contains(pills)) {
					toolbar.prepend(pills);
				}
			}
			place();
			const observer = new MutationObserver(place);
			observer.observe(document.body, { childList: true, subtree: true });
			return function () {
				observer.disconnect();
				pills.remove();
			};
		}, [analysis.seoScore, analysis.status, analysis.insightsScore]);
	}

	/** Saves the scores together with the next change of the post. */
	function useStoredScores(post, meta, analysis) {
		const { editEntityRecord } = useDispatch('core');
		const isSent = useRef(false);
		const { isDirty, type } = useSelect(function (select) {
			return { isDirty: select('core/editor').isEditedPostDirty(), type: select('core/editor').getCurrentPostType() };
		}, []);
		const stored = Number(meta._vsa_seo_score || 0);

		useEffect(function () {
			// Opening a post never marks it as changed, and the scores are no step of their own for "Undo".
			if (isDirty && (stored !== analysis.seoScore || Number(meta._vsa_seo_insights_score || 0) !== analysis.insightsScore)) {
				editEntityRecord('postType', type, post.id, {
					meta: { _vsa_seo_score: analysis.seoScore, _vsa_seo_insights_score: analysis.insightsScore }
				}, { undoIgnore: true });
			}
		}, [analysis.seoScore, analysis.insightsScore, isDirty]);

		useEffect(function () {
			if (isSent.current || isDirty || stored || !post.content) {
				return undefined;
			}
			const timer = setTimeout(function () {
				isSent.current = true;
				storeScore(post.id, analysis);
			}, 3000);
			return function () { clearTimeout(timer); };
		}, [analysis.seoScore, post.content, isDirty]);
	}

	/* Sidebar ------------------------------------------------------------------------------------- */

	function Sidebar() {
		const { editPost } = useDispatch('core/editor');
		const meta = useSelect(function (select) { return select('core/editor').getEditedPostAttribute('meta'); }, []) || {};
		const post = usePost();
		const values = useMemo(function () { return readValues(meta); }, [meta]);
		const analysis = useMemo(function () { return analyzePost(post, values); }, [post, values]);
		useStoredScores(post, meta, analysis);
		useToolbarScores(analysis);

		function change(patch) {
			if (patch.slug !== undefined) {
				editPost({ slug: patch.slug });
				return;
			}
			const next = {};
			Object.keys(patch).forEach(function (name) { next['_vsa_seo_' + name] = toMeta(name, patch[name]); });
			editPost({ meta: next });
		}

		return el(Fragment, null, [
			el(PluginSidebarMoreMenuItem, { target: 'vsa-seo-sidebar' }, 'VSA Smart SEO'),
			el(PluginSidebar, { name: 'vsa-seo-sidebar', title: 'VSA Smart SEO' }, el(Panel, {
				post: post,
				values: values,
				analysis: analysis,
				change: change,
				readPost: function () { return Object.assign({}, post, { content: readContent() }); }
			}))
		]);
	}

	wp.plugins.registerPlugin('vsa-smart-seo-suite', { icon: 'chart-line', render: Sidebar });
})(window.wp);
