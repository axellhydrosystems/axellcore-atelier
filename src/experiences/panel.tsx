import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { registerPlugin } from '@wordpress/plugins';
import { useSelect } from '@wordpress/data';
import { useEntityProp } from '@wordpress/core-data';
import { SelectControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { BR_STATES } from '../form/form-address/states';

/**
 * The experience's own fields (draw date, city, state, trip month) in the
 * document sidebar. Nothing else of the post needs a control: the title, the
 * description (the one paragraph) and the featured image are the editor's.
 */

const POST_TYPE = 'aa_experience';

function ExperiencePanel() {
	const postType = useSelect(
		( select ) =>
			(
				select( 'core/editor' ) as unknown as {
					getCurrentPostType: () => string;
				}
			 ).getCurrentPostType(),
		[]
	);
	const [ meta, setMeta ] = useEntityProp(
		'postType',
		POST_TYPE,
		'meta'
	) as unknown as [
		Record< string, string > | undefined,
		( value: Record< string, string > ) => void,
	];
	if ( postType !== POST_TYPE ) {
		return null;
	}
	const set = ( key: string ) => ( value: string ) =>
		setMeta( { ...meta, [ key ]: value } );

	return (
		<PluginDocumentSettingPanel
			name="axell-experience"
			title={ __( 'Experience', 'axellcore-atelier' ) }
		>
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				type="date"
				label={ __( 'Draw date', 'axellcore-atelier' ) }
				value={ meta?.draw_date ?? '' }
				onChange={ set( 'draw_date' ) }
			/>
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'City', 'axellcore-atelier' ) }
				value={ meta?.city ?? '' }
				onChange={ set( 'city' ) }
			/>
			<SelectControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'State', 'axellcore-atelier' ) }
				value={ meta?.state ?? '' }
				options={ [
					{ label: '—', value: '' },
					...BR_STATES.map( ( uf ) => ( { label: uf, value: uf } ) ),
				] }
				onChange={ set( 'state' ) }
			/>
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				// A month picker: the control types do not list "month" yet.
				type={ 'month' as 'date' }
				label={ __( 'Trip month', 'axellcore-atelier' ) }
				value={ meta?.trip_month ?? '' }
				onChange={ set( 'trip_month' ) }
			/>
		</PluginDocumentSettingPanel>
	);
}

export function registerExperiencePanel() {
	registerPlugin( 'axell-experience', { render: ExperiencePanel } );
}
