( function ( wp ) {
	var el = wp.element.createElement;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var ServerSideRender = wp.serverSideRender;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var TextControl = wp.components.TextControl;

	// Registers a server-rendered block, optionally with a settings panel.
	function registerBlock( name, title, settingsPanel ) {
		wp.blocks.registerBlockType( name, {
			title: title,
			edit: function ( props ) {
				var children = [];
				if ( settingsPanel ) {
					children.push( el( InspectorControls, { key: 'settings' }, el( PanelBody, { title: 'Configurações' }, settingsPanel( props ) ) ) );
				}
				children.push( el( 'div', { key: 'preview', style: { pointerEvents: 'none' } }, el( ServerSideRender, { block: name, attributes: props.attributes } ) ) );
				return el( 'div', useBlockProps(), children );
			},
			save: function () {
				return null;
			}
		} );
	}

	function textControl( props, attribute, label ) {
		return el( TextControl, {
			key: attribute,
			label: label,
			value: props.attributes[ attribute ],
			onChange: function ( value ) {
				var change = {};
				change[ attribute ] = value;
				props.setAttributes( change );
			}
		} );
	}

	registerBlock( 'neas/next-lecture', 'Próxima palestra (cartão)' );
	registerBlock( 'neas/upcoming-lectures', 'Próximas palestras (lista)', function ( props ) {
		return el( RangeControl, {
			label: 'Quantas palestras mostrar',
			min: 1,
			max: 20,
			value: props.attributes.count,
			onChange: function ( value ) { props.setAttributes( { count: value } ); }
		} );
	} );
	registerBlock( 'neas/lecture-schedule', 'Programação completa de palestras' );
	registerBlock( 'neas/past-lectures', 'Palestras anteriores (gravações)', function ( props ) {
		return el( RangeControl, {
			label: 'Quantas gravações mostrar',
			min: 1,
			max: 60,
			value: props.attributes.count,
			onChange: function ( value ) { props.setAttributes( { count: value } ); }
		} );
	} );
	registerBlock( 'neas/pix', 'Doação Pix', function ( props ) {
		return [
			textControl( props, 'key', 'Chave Pix (só números)' ),
			textControl( props, 'display', 'Chave como aparece no site' ),
			textControl( props, 'qr', 'Endereço da imagem do QR Code (opcional)' )
		];
	} );
	// The breadcrumb is drawn in the editor itself: the server preview has no current page.
	wp.blocks.registerBlockType( 'neas/breadcrumb', {
		title: 'Trilha de navegação',
		usesContext: [ 'postId', 'postType' ],
		edit: function ( props ) {
			var title = wp.data.useSelect( function ( select ) {
				var postId = props.context.postId;
				var postType = props.context.postType;
				if ( ! postId || ! postType ) {
					return '';
				}
				var record = select( 'core' ).getEditedEntityRecord( 'postType', postType, postId );
				return record && record.title ? record.title : '';
			}, [ props.context.postId, props.context.postType ] );
			return el( 'nav', useBlockProps( { className: 'neas-breadcrumb' } ),
				el( 'ol', null,
					el( 'li', null, el( 'a', { href: '#' }, 'Início' ) ),
					el( 'li', null, title || 'Título da página' )
				)
			);
		},
		save: function () {
			return null;
		}
	} );
	registerBlock( 'neas/map', 'Mapa (Google Maps)', function ( props ) {
		return textControl( props, 'address', 'Endereço' );
	} );
} )( window.wp );
