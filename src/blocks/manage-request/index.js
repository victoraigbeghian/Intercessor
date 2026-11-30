/**
 * Manage My Request Block — Editor (src/blocks/manage-request/index.js)
 *
 * Server-rendered on the front end; the editor shows a placeholder.
 *
 * @since 1.2.0
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';

registerBlockType( metadata.name, {
    edit() {
        const blockProps = useBlockProps( {
            className: 'intercessor-manage-request-editor',
        } );

        return (
            <div { ...blockProps }>
                <div className="intercessor-editor-preview">
                    <p className="intercessor-editor-label">
                        { __( 'Manage My Request', 'intercessor' ) }
                    </p>
                    <p className="intercessor-editor-hint">
                        { __(
                            'Visitors enter their receipt code here to view, edit or withdraw their prayer request. The link in the confirmation email opens this page with the code filled in.',
                            'intercessor'
                        ) }
                    </p>
                </div>
            </div>
        );
    },
    save() {
        return null;
    },
} );
