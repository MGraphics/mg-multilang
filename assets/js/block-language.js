/* MG Multilang: "Language" visibility option for blocks in the Site Editor and the widget editors. */
( function ( wp, config ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var ATTR = 'mgMultilangLang';

	wp.hooks.addFilter( 'blocks.registerBlockType', 'mg-multilang/language-attribute', function ( settings ) {
		if ( ! settings.attributes || settings.attributes[ ATTR ] ) {
			return settings;
		}
		settings.attributes = Object.assign( {}, settings.attributes );
		settings.attributes[ ATTR ] = { type: 'string', default: '' };
		return settings;
	} );

	var withLanguage = wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			var options = [ { label: __( 'All languages', 'mg-multilang' ), value: '' } ].concat(
				( config.languages || [] ).map( function ( l ) {
					return { label: l.name, value: l.code };
				} )
			);
			return el(
				wp.element.Fragment,
				null,
				el( BlockEdit, props ),
				props.isSelected
					? el(
							wp.blockEditor.InspectorControls,
							null,
							el(
								wp.components.PanelBody,
								{ title: __( 'Language', 'mg-multilang' ), initialOpen: false },
								el( wp.components.SelectControl, {
									label: __( 'Show this block in', 'mg-multilang' ),
									value: props.attributes[ ATTR ] || '',
									options: options,
									onChange: function ( v ) {
										var next = {};
										next[ ATTR ] = v;
										props.setAttributes( next );
									},
								} )
							)
					  )
					: null
			);
		};
	}, 'mgMultilangWithLanguage' );

	wp.hooks.addFilter( 'editor.BlockEdit', 'mg-multilang/language-control', withLanguage );
} )( window.wp, window.mgMultilangBlockLanguage || {} );
