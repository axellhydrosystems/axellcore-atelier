import {
	registerBlockBindingsSource,
	registerBlockVariation,
} from '@wordpress/blocks';
import type { BlockVariation } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
// Not listed in package.json: wp-scripts maps it to the wp.date global.
// eslint-disable-next-line import/no-extraneous-dependencies
import { dateI18n } from '@wordpress/date';
import { __, _x, sprintf } from '@wordpress/i18n';
import { registerExperiencePanel } from './panel';

/**
 * The landing's experiences: the block bindings source that fills the cards of
 * the Query Loop in the editor (the same values the server renders, see
 * includes/class-experience-bindings.php), the "Experiences" Query Loop
 * variation and the sidebar panel with the experience's fields.
 */

const SOURCE = 'axellcore-atelier/experience';
const POST_TYPE = 'aa_experience';

interface Post {
	title?: string | { raw?: string; rendered?: string };
	content?: string | { raw?: string; rendered?: string };
	featured_media?: number;
	meta?: Record< string, string >;
}

interface Media {
	source_url?: string;
	alt_text?: string;
}

const text = ( value: Post[ 'title' ] ): string =>
	typeof value === 'string' ? value : ( value?.raw ?? value?.rendered ?? '' );

/**
 * Format a date in the site language, at midday so the day never shifts.
 *
 * @param pattern Date format (PHP style).
 * @param date    Y-m-d, or Y-m-d for the month (day 15).
 */
const format = ( pattern: string, date: string ): string =>
	dateI18n( pattern, `${ date }T12:00:00` );

/**
 * The inner HTML of the first paragraph of the post content.
 *
 * @param content Post content (block markup, or its rendered HTML).
 */
const description = ( content: string ): string => {
	const html = content.replace( /<!--[\s\S]*?-->/g, '' ).trim();
	const match = html.match( /^<p[^>]*>([\s\S]*?)<\/p>/ );
	return match ? match[ 1 ] : html;
};

const escapeHtml = ( value: string ): string =>
	value
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' );

function valueOf( key: string, post: Post, media: Media | undefined ) {
	const meta = post.meta ?? {};
	switch ( key ) {
		case 'draw':
			return meta.draw_date
				? sprintf(
						/* translators: %s: the draw date, e.g. "January 20". */
						_x(
							'Prize draw · %s',
							'experience draw label',
							'axellcore-atelier'
						),
						format(
							_x(
								'F j',
								'experience draw date format',
								'axellcore-atelier'
							),
							meta.draw_date
						)
					)
				: '';
		case 'title':
			return escapeHtml( text( post.title ) );
		case 'place':
			return meta.city || meta.state
				? `<em>${ escapeHtml( meta.city ?? '' ) } | ${ escapeHtml( meta.state ?? '' ) }</em>`
				: '';
		case 'trip':
			return meta.trip_month
				? sprintf(
						/* translators: %s: the month name, e.g. "February". */
						_x(
							'Trip in %s',
							'experience trip label',
							'axellcore-atelier'
						),
						format( 'F', `${ meta.trip_month }-15` )
					)
				: '';
		case 'description':
			return description( text( post.content ) );
		case 'image_id':
			return post.featured_media ?? 0;
		case 'image_url':
			return media?.source_url ?? '';
		case 'image_alt':
			return (
				media?.alt_text ||
				[ text( post.title ), meta.city ]
					.filter( Boolean )
					.join( ' — ' )
			);
	}
	return undefined;
}

registerBlockBindingsSource( {
	name: SOURCE,
	label: __( 'Experience', 'axellcore-atelier' ),
	usesContext: [ 'postId', 'postType' ],
	getValues( {
		select,
		context,
		bindings,
	}: {
		select: ( store: unknown ) => {
			getEntityRecord: ( ...args: unknown[] ) => Post | undefined;
			getEditedEntityRecord: ( ...args: unknown[] ) => Post | undefined;
			getMedia: ( id: number ) => Media | undefined;
		};
		context: { postId?: number; postType?: string };
		bindings: Record< string, { args?: { key?: string } } >;
	} ) {
		if ( context.postType !== POST_TYPE || ! context.postId ) {
			return {};
		}
		const store = select( coreStore );
		const post =
			store.getEditedEntityRecord(
				'postType',
				POST_TYPE,
				context.postId
			) ?? store.getEntityRecord( 'postType', POST_TYPE, context.postId );
		if ( ! post ) {
			return {};
		}
		const media = post.featured_media
			? store.getMedia( post.featured_media )
			: undefined;
		const values: Record< string, unknown > = {};
		for ( const [ attribute, binding ] of Object.entries( bindings ) ) {
			values[ attribute ] = valueOf(
				binding.args?.key ?? '',
				post,
				media
			);
		}
		return values;
	},
} );

// `allowedControls` is a core/query variation setting the types do not list yet.
const queryVariation = {
	name: SOURCE + 's',
	title: __( 'Experiences', 'axellcore-atelier' ),
	description: __(
		'Shows the experiences, ordered by draw date.',
		'axellcore-atelier'
	),
	icon: 'calendar-alt',
	scope: [ 'inserter' ],
	attributes: {
		namespace: 'axellcore-atelier/experiences',
		query: {
			perPage: 100,
			pages: 0,
			offset: 0,
			postType: POST_TYPE,
			order: 'asc',
			orderBy: 'date',
			author: '',
			search: '',
			exclude: [],
			sticky: '',
			inherit: false,
		},
	},
	allowedControls: [],
	isActive: [ 'namespace' ],
};
registerBlockVariation(
	'core/query',
	queryVariation as unknown as BlockVariation
);

registerExperiencePanel();
