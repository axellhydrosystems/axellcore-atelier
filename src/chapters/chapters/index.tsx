import { registerBlockType } from '@wordpress/blocks';
import metadata from './block.json';
import Edit from './edit';
import save from './save';
import type { ChaptersAttributes } from './types';

registerBlockType< ChaptersAttributes >( metadata.name, {
	edit: Edit,
	save,
} as unknown as Parameters<
	typeof registerBlockType< ChaptersAttributes >
>[ 1 ] );
