(function (wp) {
	'use strict';

	const { registerBlockType } = wp.blocks;
	const { createElement: el } = wp.element;
	const { useBlockProps } = wp.blockEditor;

	registerBlockType('vsa-smart-seo-suite/breadcrumbs', {
		apiVersion: 3,
		title: 'VSA SEO Breadcrumbs',
		description: 'Displays accessible navigation breadcrumbs synced with Schema.org BreadcrumbList.',
		icon: 'arrow-right-alt2',
		category: 'widgets',
		edit: function () {
			return el('div', useBlockProps(), el(wp.serverSideRender, { block: 'vsa-smart-seo-suite/breadcrumbs' }));
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
