/**
 * Mappetta — "Places Map" block, editor side.
 *
 * The real map is drawn on the front end. In the editor the block shows a
 * card with the number of places and the options in the sidebar: a live map
 * inside the editor canvas would only slow writing down.
 */
(function (wp) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var _n = wp.i18n._n;
	var be = wp.blockEditor;
	var c = wp.components;
	var data = window.mappettaBlock || { count: 0, regions: [], manageUrl: '' };

	wp.blocks.registerBlockType('mappetta/map', {
		edit: function (props) {
			var a = props.attributes;
			var set = props.setAttributes;

			var regionOptions = [{ label: __('All regions', 'mappetta'), value: '' }].concat(
				(data.regions || []).map(function (r) { return { label: r, value: r }; })
			);

			var sidebar = el(be.InspectorControls, null,
				el(c.PanelBody, { title: __('Map settings', 'mappetta'), initialOpen: true },
					el(c.RangeControl, {
						label: __('Height (px)', 'mappetta'),
						value: a.height,
						min: 240,
						max: 1200,
						step: 20,
						onChange: function (v) { set({ height: v || 560 }); }
					}),
					el(c.ToggleControl, {
						label: __('Show the numbers', 'mappetta'),
						checked: a.stats,
						onChange: function (v) { set({ stats: v }); },
						__nextHasNoMarginBottom: true
					}),
					el(c.ToggleControl, {
						label: __('Show the search box', 'mappetta'),
						checked: a.search,
						onChange: function (v) { set({ search: v }); },
						__nextHasNoMarginBottom: true
					}),
					el(c.ToggleControl, {
						label: __('Show the region filters', 'mappetta'),
						checked: a.filters,
						onChange: function (v) { set({ filters: v }); },
						__nextHasNoMarginBottom: true
					}),
					el(c.SelectControl, {
						label: __('Initial view', 'mappetta'),
						value: a.fit,
						options: [
							{ label: __('Fit all places', 'mappetta'), value: 'all' },
							{ label: __('Fit the country with most places', 'mappetta'), value: 'main' }
						],
						onChange: function (v) { set({ fit: v }); },
						__nextHasNoMarginBottom: true
					}),
					el(c.SelectControl, {
						label: __('Only one region', 'mappetta'),
						value: a.region,
						options: regionOptions,
						onChange: function (v) { set({ region: v }); },
						__nextHasNoMarginBottom: true
					})
				)
			);

			var summary = data.count
				? sprintf(
					/* translators: %d: number of places. */
					_n('%d place with coordinates will be shown on the map.', '%d places with coordinates will be shown on the map.', data.count, 'mappetta'),
					data.count
				)
				: __('No places with coordinates yet: add some under Mappetta, or import a CSV file.', 'mappetta');

			var children = [el('p', { key: 'p' }, summary)];

			if (a.region) {
				children.push(el('p', { key: 'r' }, sprintf(
					/* translators: %s: region name. */
					__('Only the region: %s', 'mappetta'),
					a.region
				)));
			}

			if (data.manageUrl) {
				children.push(el(c.ExternalLink, { key: 'l', href: data.manageUrl }, __('Manage places', 'mappetta')));
			}

			return el('div', be.useBlockProps(),
				sidebar,
				el(c.Placeholder, {
					icon: 'location-alt',
					label: __('Places Map (Mappetta)', 'mappetta'),
					instructions: __('OpenStreetMap, free, no API key. The map is drawn on the published page.', 'mappetta')
				}, el('div', null, children))
			);
		},

		save: function () {
			return null; /* rendered by PHP */
		}
	});
})(window.wp);
