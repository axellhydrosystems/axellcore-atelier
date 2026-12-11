/**
 * axell/page-break: a page break of the regulation's PDF (rendered as the
 * span regulation.css and the paginator read; the web page hides it).
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import './editor.scss';

function Edit() {
	return (
		<div { ...useBlockProps( { className: 'aa-page-break' } ) }>
			<span>{ __( 'Page break', 'axellcore-atelier' ) }</span>
		</div>
	);
}

registerBlockType( metadata.name, {
	...metadata,
	edit: Edit,
	save: () => null,
} as unknown as Parameters< typeof registerBlockType >[ 1 ] );
