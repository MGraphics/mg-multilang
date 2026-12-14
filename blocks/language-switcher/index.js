/* MG Multilang: language switcher block (editor). Rendered on the server. */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var SSR = wp.serverSideRender;

	wp.blocks.registerBlockType( 'mg-multilang/language-switcher', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = be.useBlockProps();
			return el(
				wp.element.Fragment,
				null,
				el(
					be.InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: __( 'Settings', 'mg-multilang' ) },
						el( c.SelectControl, {
							label: __( 'Display', 'mg-multilang' ),
							value: a.display,
							options: [
								{ label: __( 'List', 'mg-multilang' ), value: 'list' },
								{ label: __( 'Dropdown', 'mg-multilang' ), value: 'dropdown' },
							],
							onChange: function ( v ) {
								set( { display: v } );
							},
						} ),
						el( c.SelectControl, {
							label: __( 'Show', 'mg-multilang' ),
							value: a.show,
							options: [
								{ label: __( 'Language name', 'mg-multilang' ), value: 'name' },
								{ label: __( 'Language code', 'mg-multilang' ), value: 'code' },
								{ label: __( 'Flag', 'mg-multilang' ), value: 'flag' },
								{ label: __( 'Flag and name', 'mg-multilang' ), value: 'flag_name' },
								{ label: __( 'Flag and code', 'mg-multilang' ), value: 'flag_code' },
							],
							onChange: function ( v ) {
								set( { show: v } );
							},
						} ),
						el( c.ToggleControl, {
							label: __( 'Hide the current language', 'mg-multilang' ),
							checked: !! a.hideCurrent,
							onChange: function ( v ) {
								set( { hideCurrent: v } );
							},
						} ),
						el( c.ToggleControl, {
							label: __( 'Hide languages without a translation of this page', 'mg-multilang' ),
							checked: !! a.hideUntranslated,
							onChange: function ( v ) {
								set( { hideUntranslated: v } );
							},
						} )
					)
				),
				el( 'div', blockProps, el( SSR, { block: 'mg-multilang/language-switcher', attributes: a } ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
