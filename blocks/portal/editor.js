/**
 * MyBoardroomVault portal block (editor). Plain JavaScript, no build step.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'myboardroomvault/portal', {
		edit: function ( props ) {
			var a = props.attributes;
			return el(
				'div',
				wp.blockEditor.useBlockProps(),
				el(
					wp.blockEditor.InspectorControls,
					null,
					el(
						wp.components.PanelBody,
						{ title: __( 'Portal settings', 'myboardroomvault' ), initialOpen: true },
						el( wp.components.TextControl, {
							label: __( 'Portal name', 'myboardroomvault' ),
							help: __( 'Leave blank to use your organization name.', 'myboardroomvault' ),
							value: a.title,
							onChange: function ( v ) { props.setAttributes( { title: v } ); }
						} )
					)
				),
				el(
					'div',
					{ className: 'mydl-portal-placeholder' },
					el( 'strong', null, __( 'MyBoardroomVault', 'myboardroomvault' ) ),
					el( 'p', null, __( 'Visitors see a sign-in form here. Signed-in members see documents, meetings and requests; managers can add and edit documents and meetings.', 'myboardroomvault' ) )
				)
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
