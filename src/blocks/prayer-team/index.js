import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';

registerBlockType( metadata.name, {
	edit() {
		const props = useBlockProps( { className: 'intercessor-team-editor' } );
		return (
			<div { ...props }>
				<p><strong>{ __( 'Prayer Team Dashboard', 'intercessor' ) }</strong></p>
				<p>{ __( 'Team members can filter requests, view their activity, and record a prayer. Private requests are visible to authorized team members.', 'intercessor' ) }</p>
			</div>
		);
	},

	save() {
		return null;
	},
} );
