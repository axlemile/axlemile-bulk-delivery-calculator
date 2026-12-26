/**
 * AxleMile Bulk Delivery Calculator - Native Gutenberg Block (Plain ES5)
 * Uses WordPress core wp.blocks, wp.element, wp.blockEditor, wp.components, and wp.serverSideRender.
 */
(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element || !wp.blockEditor || !wp.components) {
		return;
	}

	var registerBlockType = wp.blocks.registerBlockType;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var SelectControl = wp.components.SelectControl;
	var ServerSideRender = wp.serverSideRender;
	var __ = wp.i18n && wp.i18n.__ ? wp.i18n.__ : function (str) { return str; };

	var materialOptions = (window.axlemileBlockData && window.axlemileBlockData.materials)
		? window.axlemileBlockData.materials
		: [{ label: __('Default (first configured SKU)', 'axlemile-bulk-delivery-calculator'), value: '' }];

	registerBlockType('axlemile/bulk-delivery-calculator', {
		apiVersion: 3,
		title: __('AxleMile Bulk Delivery Calculator', 'axlemile-bulk-delivery-calculator'),
		description: __('Interactive dump truck delivery quote calculator for gravel, sand, topsoil, mulch, firewood, and rock salt.', 'axlemile-bulk-delivery-calculator'),
		icon: 'calculator',
		category: 'widgets',
		keywords: [
			__('delivery', 'axlemile-bulk-delivery-calculator'),
			__('dump truck', 'axlemile-bulk-delivery-calculator'),
			__('gravel', 'axlemile-bulk-delivery-calculator'),
			__('mulch', 'axlemile-bulk-delivery-calculator'),
			__('axlemile', 'axlemile-bulk-delivery-calculator')
		],
		attributes: {
			title: {
				type: 'string',
				default: ''
			},
			material: {
				type: 'string',
				default: ''
			},
			accent: {
				type: 'string',
				default: ''
			},
			originZip: {
				type: 'string',
				default: ''
			}
		},
		edit: function (props) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps ? useBlockProps() : {};

			var inspector = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{
						title: __('Calculator Overrides', 'axlemile-bulk-delivery-calculator'),
						initialOpen: true
					},
					el(TextControl, {
						label: __('Widget Title Override', 'axlemile-bulk-delivery-calculator'),
						value: attributes.title || '',
						placeholder: __('Bulk Delivery Quote Calculator', 'axlemile-bulk-delivery-calculator'),
						onChange: function (val) {
							setAttributes({ title: val });
						}
					}),
					el(SelectControl, {
						label: __('Default Material SKU', 'axlemile-bulk-delivery-calculator'),
						value: attributes.material || '',
						options: materialOptions,
						onChange: function (val) {
							setAttributes({ material: val });
						}
					}),
					el(TextControl, {
						label: __('Accent Hex Color Override (Optional)', 'axlemile-bulk-delivery-calculator'),
						value: attributes.accent || '',
						placeholder: '#1447E6',
						help: __('Leave blank to use the accent color in Settings > AxleMile Delivery.', 'axlemile-bulk-delivery-calculator'),
						onChange: function (val) {
							setAttributes({ accent: val });
						}
					}),
					el(TextControl, {
						label: __('Origin 5-Digit ZIP Override (Optional)', 'axlemile-bulk-delivery-calculator'),
						value: attributes.originZip || '',
						placeholder: '43215',
						help: __('Useful when embedding separate calculators for multiple yard locations.', 'axlemile-bulk-delivery-calculator'),
						onChange: function (val) {
							setAttributes({ originZip: val.replace(/[^0-9]/g, '').slice(0, 5) });
						}
					})
				)
			);

			var preview = ServerSideRender
				? el(ServerSideRender, {
					block: 'axlemile/bulk-delivery-calculator',
					attributes: attributes
				})
				: el(
					'div',
					{ className: 'axlemile-block-placeholder' },
					__('AxleMile Bulk Delivery Calculator preview loads on the frontend.', 'axlemile-bulk-delivery-calculator')
				);

			return el(
				Fragment,
				null,
				inspector,
				el('div', blockProps, preview)
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
