(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element) {
		return;
	}

	const { registerBlockType } = wp.blocks;
	const { createElement: el } = wp.element;
	const ServerSideRender = wp.serverSideRender;

	registerBlockType('vsa-smart-seo-suite/breadcrumbs', {
		title: 'VSA SEO Breadcrumbs',
		description: 'Displays accessible navigation breadcrumbs synced with Schema.org BreadcrumbList.',
		icon: 'arrow-right-alt2',
		category: 'widgets',
		edit: function () {
			if (ServerSideRender) {
				return el(ServerSideRender, { block: 'vsa-smart-seo-suite/breadcrumbs' });
			}
			return el('div', { style: { padding: '10px', border: '1px dashed #cbd5e1' } }, 'VSA Smart SEO Breadcrumbs');
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
