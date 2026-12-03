/**
 * MyBoardroomVault document list block (editor). Plain JavaScript, no build step.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var ToggleControl = wp.components.ToggleControl;
	var TextControl = wp.components.TextControl;
	var ServerSideRender = wp.serverSideRender;
	var categories = ( window.mydlBlock && window.mydlBlock.categories ) || [];

	wp.blocks.registerBlockType( 'myboardroomvault/library', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Library settings', 'myboardroomvault' ), initialOpen: true },
						el( TextControl, {
							label: __( 'Library title', 'myboardroomvault' ),
							help: __( 'Leave blank to use your site name.', 'myboardroomvault' ),
							value: a.title,
							onChange: function ( v ) { set( { title: v } ); }
						} ),
						el( SelectControl, {
							label: __( 'Show', 'myboardroomvault' ),
							value: a.view,
							options: [
								{ label: __( 'Documents and meetings', 'myboardroomvault' ), value: 'both' },
								{ label: __( 'Documents only', 'myboardroomvault' ), value: 'documents' },
								{ label: __( 'Meetings only', 'myboardroomvault' ), value: 'meetings' }
							],
							onChange: function ( v ) { set( { view: v } ); }
						} ),
						el( SelectControl, {
							label: __( 'Layout', 'myboardroomvault' ),
							value: a.layout,
							options: [
								{ label: __( 'Table', 'myboardroomvault' ), value: 'table' },
								{ label: __( 'Cards', 'myboardroomvault' ), value: 'grid' }
							],
							onChange: function ( v ) { set( { layout: v } ); }
						} ),
						el( SelectControl, {
							label: __( 'Only this category', 'myboardroomvault' ),
							value: a.category,
							options: categories,
							onChange: function ( v ) { set( { category: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Show search and filters', 'myboardroomvault' ),
							checked: !! a.showSearch,
							onChange: function ( v ) { set( { showSearch: v } ); }
						} )
					)
				),
				el( ServerSideRender, { block: 'myboardroomvault/library', attributes: a } )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
