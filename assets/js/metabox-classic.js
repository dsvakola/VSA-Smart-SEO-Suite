/**
 * Shows the SEO panel in a box below the text of the classic editor. The settings are saved with the form.
 */
(function (window) {
	'use strict';

	const root = document.getElementById('vsa-seo-classic-root');
	if (!root) {
		return;
	}

	const { createRoot, useEffect, useLayoutEffect, useMemo, useRef, useState } = window.wp.element;
	const { decodeSlug } = window.VsaSeoAnalyzer;
	const { TEXT, analyzePost, fillValues, scoreText, storeScore } = window.VsaSeoEditor;
	const { Panel, el } = window.VsaSeoPanel;
	const cfg = window.vsaSeoEditorData;

	/* The form ------------------------------------------------------------------------------------ */

	function fieldValue(id) {
		const field = document.getElementById(id);
		return field ? field.value : '';
	}

	// Text of a WordPress editor field, from its visual or its text tab.
	function editorValue(id) {
		const visual = window.tinymce && window.tinymce.get(id);
		return visual && !visual.isHidden() ? visual.getContent() : fieldValue(id);
	}

	/** What the writer typed. */
	function readPost() {
		// A draft has no saved slug yet: WordPress shows the one it would get below the title.
		const shownSlug = document.getElementById('editable-post-name-full') || document.getElementById('editable-post-name');
		const imageBox = document.querySelector('#postimagediv .inside');
		const image = imageBox && imageBox.querySelector('img');
		return {
			id: cfg.postId,
			title: fieldValue('title'),
			slug: decodeSlug(fieldValue('post_name') || (shownSlug ? shownSlug.textContent : '')),
			content: editorValue('content'),
			excerpt: editorValue('excerpt'),
			isProtected: Boolean(fieldValue('post_password')),
			featuredImage: imageBox ? (image ? image.src : '') : cfg.featuredImage,
			canEditSlug: Boolean(document.getElementById('post_name'))
		};
	}

	function writeSlug(slug) {
		document.getElementById('post_name').value = slug;
		['editable-post-name', 'editable-post-name-full'].forEach(function (id) {
			const shown = document.getElementById(id);
			if (shown) {
				shown.textContent = slug;
			}
		});
	}

	/** Puts the settings into the hidden fields that are saved with the post. */
	function writeFields(values, analysis) {
		const all = Object.assign({}, values, { score: analysis.seoScore, insights_score: analysis.insightsScore });
		Object.keys(all).forEach(function (name) {
			const value = typeof all[name] === 'boolean' ? (all[name] ? '1' : '') : all[name];
			root.parentNode.querySelector('[name="vsa_seo_meta[' + name + ']"]').value = typeof value === 'object' ? JSON.stringify(value) : value;
		});
	}

	/** Calls a function when the writer pauses after changing the title, the text, the excerpt or the slug. */
	function watchForm(onPause) {
		let timer = null;
		const wait = function () {
			window.clearTimeout(timer);
			timer = window.setTimeout(onPause, 500);
		};
		['title', 'content', 'excerpt', 'post_name', 'post_password'].forEach(function (id) {
			const field = document.getElementById(id);
			if (field) {
				field.addEventListener('input', wait);
			}
		});
		window.jQuery(document).on('tinymce-editor-init', function (event, visual) {
			if (visual.id === 'content' || visual.id === 'excerpt') {
				visual.on('keyup change', wait);
				wait();
			}
		});
	}

	/* The box ------------------------------------------------------------------------------------- */

	function Box() {
		const [post, setPost] = useState(readPost);
		const [values, setValues] = useState(function () { return fillValues(cfg.meta); });
		const analysis = useMemo(function () { return analyzePost(post, values); }, [post, values]);
		const latest = useRef(values);
		latest.current = values;

		useLayoutEffect(function () { writeFields(values, analysis); }, [values, analysis]);

		useEffect(function () {
			watchForm(function () { setPost(readPost()); });
			root.closest('form').addEventListener('submit', function () {
				writeFields(latest.current, analyzePost(readPost(), latest.current));
			});
			if (!cfg.meta.score) {
				window.setTimeout(function () { storeScore(cfg.postId, analyzePost(readPost(), latest.current)); }, 3000);
			}
		}, []);

		function change(patch) {
			if (patch.slug !== undefined) {
				writeSlug(patch.slug);
				setPost(readPost());
				return;
			}
			setValues(function (old) { return Object.assign({}, old, patch); });
		}

		return el('div', null, [
			el('div', { className: 'vsa-seo-classic-header' }, [
				el('span', { className: 'vsa-seo-score-pill is-' + analysis.status, title: TEXT.scoreTip }, scoreText(analysis)),
				el('span', { className: 'vsa-seo-score-pill is-insights', title: TEXT.insightsTip }, scoreText(analysis, true))
			]),
			el(Panel, { post: post, values: values, analysis: analysis, change: change, readPost: readPost, isWide: true })
		]);
	}

	createRoot(root).render(el(Box));
})(window);
