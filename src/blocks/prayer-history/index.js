import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';

registerBlockType( metadata.name, {
    edit() {
        const props = useBlockProps( { className: 'intercessor-prayer-history-editor' } );

        return (
            <div { ...props }>
                <p><strong>{ __( 'My Prayer Requests', 'intercessor' ) }</strong></p>
                <p>{ __( 'Signed-in users see their own prayer history. Guests can enter their receipt code to manage a request.', 'intercessor' ) }</p>
            </div>
        );
    },

    save() {
        return null;
    },
} );
