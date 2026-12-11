/**
 * axell/regulation-contents: the regulation's list of chapters and terms.
 * Built on render from the document's sections (Regulation_Markup); shown
 * here from the same sections, live, as the page shows it, as text (the
 * links are the page's).
 */
import { registerBlockType } from '@wordpress/blocks';
import {
	store as blockEditorStore,
	useBlockProps,
} from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import metadata from './block.json';

type Entry = { id: string; label: string; terms: boolean };

type BlockInstance = {
	clientId: string;
	name: string;
	attributes: {
		className?: string;
		content?: string;
		metadata?: { name?: string };
	};
	innerBlocks: BlockInstance[];
};

const plain = ( html: string ) => {
	const div = document.createElement( 'div' );
	div.innerHTML = html;
	return ( div.textContent ?? '' ).trim();
};

function Edit( { clientId }: { clientId: string } ) {
	const entries = useSelect(
		( select ) => {
			const editor = select( blockEditorStore ) as unknown as {
				getBlockParents: ( id: string ) => string[];
				getBlockName: ( id: string ) => string | null;
				getBlocks: ( root?: string | null ) => BlockInstance[];
			};
			const root = editor
				.getBlockParents( clientId )
				.find(
					( id ) => 'axell/regulation' === editor.getBlockName( id )
				);
			const list: Entry[] = [];
			if ( ! root ) {
				return list;
			}
			editor.getBlocks( root ).forEach( ( block ) => {
				const classes = String(
					block.attributes.className ?? ''
				).split( ' ' );
				const terms = classes.includes( 'terms' );
				if (
					'core/group' !== block.name ||
					( ! terms && ! classes.includes( 'chapter' ) )
				) {
					return;
				}
				const heading = block.innerBlocks.find(
					( inner ) => 'core/heading' === inner.name
				);
				const name = block.attributes.metadata?.name;
				list.push( {
					id: block.clientId,
					terms,
					label:
						name ||
						( heading
							? plain(
									String( heading.attributes.content ?? '' )
								)
							: '' ),
				} );
			} );
			return list;
		},
		[ clientId ]
	);

	return (
		<ol { ...useBlockProps( { className: 'toc__list' } ) }>
			{ entries.map( ( entry ) => (
				<li
					key={ entry.id }
					className={ entry.terms ? 'toc__item--terms' : undefined }
				>
					<span className="toc__entry">{ entry.label }</span>
				</li>
			) ) }
		</ol>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => null,
} as unknown as Parameters< typeof registerBlockType >[ 1 ] );
