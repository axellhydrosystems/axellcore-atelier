<?php
/**
 * The regulation's fields: the data that appears in more than one place
 * (company, CNPJ, address, edition, dates, contacts, terms). They are
 * attributes of the axell/regulation block, edited once in its panel, and
 * the text refers to them as {name} placeholders, replaced on render.
 *
 * A placeholder is matched by the field's slug, its English label or its
 * translated label, ignoring case, accents, spaces, hyphens and underscores:
 * {address}, {endereco} and {endereço} are the same field. An unknown
 * {name} is left as it is.
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field definitions, default values and placeholder replacement.
 */
final class Regulation_Fields {

	/**
	 * Placeholder slug => block attribute. `date_long` and the short `date`
	 * come from the `date` attribute (Y-m-d).
	 */
	const ATTRIBUTES = array(
		'company'   => 'company',
		'document'  => 'document',
		'address'   => 'address',
		'city'      => 'city',
		'state'     => 'state',
		'postal'    => 'postal',
		'edition'   => 'edition',
		'version'   => 'version',
		'date'      => 'date',
		'year'      => 'year',
		'date_long' => 'date',
	);

	/**
	 * The labels of labels() untranslated, so English names work in every
	 * locale.
	 */
	const ENGLISH_LABELS = array(
		'company'   => 'Company',
		'document'  => 'Document',
		'address'   => 'Address',
		'city'      => 'City',
		'state'     => 'State',
		'postal'    => 'Postal code',
		'edition'   => 'Edition',
		'version'   => 'Version',
		'date'      => 'Date',
		'year'      => 'Year',
		'date_long' => 'Long date',
	);

	/**
	 * Names of the placeholders in the text, translated (pt_BR: razao_social,
	 * cnpj, endereco…). Compared normalized (normalize(): remove_accents(),
	 * so {endereço} and {endereco} are the same).
	 *
	 * @return array<string,string> Slug => translated name.
	 */
	public static function slugs() {
		return array(
			/* translators: name of a placeholder in the regulation text, written between braces: lower case, words joined by _. */
			'company'   => _x( 'company', 'regulation placeholder', 'axellcore-atelier' ),
			'document'  => _x( 'document', 'regulation placeholder', 'axellcore-atelier' ),
			'address'   => _x( 'address', 'regulation placeholder', 'axellcore-atelier' ),
			'city'      => _x( 'city', 'regulation placeholder', 'axellcore-atelier' ),
			'state'     => _x( 'state', 'regulation placeholder', 'axellcore-atelier' ),
			'postal'    => _x( 'postal', 'regulation placeholder', 'axellcore-atelier' ),
			'edition'   => _x( 'edition', 'regulation placeholder', 'axellcore-atelier' ),
			'year'      => _x( 'year', 'regulation placeholder', 'axellcore-atelier' ),
			'version'   => _x( 'version', 'regulation placeholder', 'axellcore-atelier' ),
			'date'      => _x( 'date', 'regulation placeholder', 'axellcore-atelier' ),
			'date_long' => _x( 'date_long', 'regulation placeholder', 'axellcore-atelier' ),
		);
	}

	/**
	 * Labels of the placeholders, translated (pt_BR: Razão social, CNPJ,
	 * Endereço…). The normalized translated label is the placeholder's
	 * name in that language.
	 *
	 * @return array<string,string> Slug => label.
	 */
	public static function labels() {
		return array(
			'company'   => _x( 'Company', 'regulation field', 'axellcore-atelier' ),
			'document'  => _x( 'Document', 'regulation field', 'axellcore-atelier' ),
			'address'   => _x( 'Address', 'regulation field', 'axellcore-atelier' ),
			'city'      => _x( 'City', 'regulation field', 'axellcore-atelier' ),
			'state'     => _x( 'State', 'regulation field', 'axellcore-atelier' ),
			'postal'    => _x( 'Postal code', 'regulation field', 'axellcore-atelier' ),
			'edition'   => _x( 'Edition', 'regulation field', 'axellcore-atelier' ),
			'version'   => _x( 'Version', 'regulation field', 'axellcore-atelier' ),
			'date'      => _x( 'Date', 'regulation field', 'axellcore-atelier' ),
			'year'      => _x( 'Year', 'regulation field', 'axellcore-atelier' ),
			'date_long' => _x( 'Long date', 'regulation field', 'axellcore-atelier' ),
		);
	}

	/**
	 * Values written into a new page (the approved regulation's data), in
	 * the current locale.
	 *
	 * @return array<string,string> Attribute => value.
	 */
	public static function defaults() {
		return array(
			'company'  => 'AXELL HIDROSSISTEMAS LTDA',
			'document' => '00.980.154/0001-97',
			'address'  => 'Avenida Imperatriz Leopoldina, 271',
			'city'     => 'Nova Prata',
			'state'    => 'RS',
			'postal'   => '95320-000',
			'edition'  => 'Lumière',
			'year'     => '2026',
			'version'  => '1.0',
			'date'     => '2026-12-07',
		);
	}

	/**
	 * A placeholder name as compared: lower case, no accents, letters and
	 * digits only.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function normalize( $name ) {
		return (string) preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( $name ) ) );
	}

	/**
	 * Normalized name => slug, for the slugs, their translated names and
	 * their English and translated labels.
	 *
	 * @return array<string,string>
	 */
	public static function names() {
		static $cache = array();
		$locale       = determine_locale();
		if ( isset( $cache[ $locale ] ) ) {
			return $cache[ $locale ];
		}
		$names = array();
		foreach ( self::labels() as $slug => $label ) {
			$names[ self::normalize( $label ) ] = $slug;
		}
		// The English labels too, whatever the locale.
		foreach ( self::ENGLISH_LABELS as $slug => $label ) {
			$names[ self::normalize( $label ) ] = $slug;
		}
		// The slugs and their translated names last: they win over a label.
		foreach ( self::slugs() as $slug => $name ) {
			$names[ self::normalize( $slug ) ] = $slug;
			$names[ self::normalize( $name ) ] = $slug;
		}
		$cache[ $locale ] = $names;
		return $names;
	}

	/**
	 * The value of a placeholder, as HTML.
	 *
	 * @param string              $slug  Placeholder slug.
	 * @param array<string,mixed> $attrs Block attributes.
	 * @return string
	 */
	public static function value( $slug, array $attrs ) {
		$key   = self::ATTRIBUTES[ $slug ];
		$value = isset( $attrs[ $key ] ) && is_scalar( $attrs[ $key ] ) ? trim( (string) $attrs[ $key ] ) : '';
		if ( 'date' === $key ) {
			$time = '' !== $value ? strtotime( $value . ' 12:00:00 UTC' ) : false;
			if ( false === $time ) {
				return '';
			}
			$utc = new \DateTimeZone( 'UTC' );
			if ( 'date_long' === $slug ) {
				/* translators: date format of the regulation's cover, see https://www.php.net/manual/datetime.format.php */
				return esc_html( wp_date( _x( 'F j, Y', 'regulation long date', 'axellcore-atelier' ), $time, $utc ) );
			}
			/* translators: short date format of the regulation, see https://www.php.net/manual/datetime.format.php */
			return esc_html( wp_date( _x( 'm/d/Y', 'regulation short date', 'axellcore-atelier' ), $time, $utc ) );
		}
		return esc_html( $value );
	}

	/**
	 * Replace the placeholders of rendered text.
	 *
	 * @param string              $html  Markup.
	 * @param array<string,mixed> $attrs Block attributes.
	 * @return string
	 */
	public static function replace( $html, array $attrs ) {
		$names = self::names();
		return (string) preg_replace_callback(
			'/\{([^{}<>"\s][^{}<>"]{0,40})\}/u',
			static function ( $m ) use ( $names, $attrs ) {
				$key = self::normalize( $m[1] );
				return isset( $names[ $key ] ) ? self::value( $names[ $key ], $attrs ) : $m[0];
			},
			$html
		);
	}
}
