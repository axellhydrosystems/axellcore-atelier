/**
 * axell/regulation-actions ("Regulation buttons"): the row of the
 * regulation's buttons, a container of axell/regulation-action blocks (the
 * page's header part and the dialog's header). A dynamic block: the saved
 * markup is only the inner blocks.
 */
import { registerBlockType } from '@wordpress/blocks';
import {
	InnerBlocks,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import { buttons as buttonsIcon } from '@wordpress/icons';
import metadata from './block.json';
import './style.scss';
import { PRIMARY, SECONDARY } from './looks';

function Edit() {
	const innerBlocksProps = useInnerBlocksProps(
		useBlockProps( { className: 'aa-regulation-actions' } ),
		{
			orientation: 'horizontal',
			renderAppender: InnerBlocks.ButtonBlockAppender,
		}
	);
	return <div { ...innerBlocksProps } />;
}

registerBlockType( metadata.name, {
	icon: buttonsIcon,
	// The block type's template; the buttons' labels and looks are written
	// explicitly in each block (the header part and the dialog's markup).
	template: [
		[
			'axell/regulation-action',
			{ action: 'pdf', label: 'Open PDF', ...SECONDARY },
		],
		[
			'axell/regulation-action',
			{ action: 'close', label: 'Close', ...PRIMARY },
		],
	],
	edit: Edit,
	save: () => <InnerBlocks.Content />,
} as unknown as Parameters< typeof registerBlockType >[ 1 ] );
