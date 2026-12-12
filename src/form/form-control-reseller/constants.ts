/** Source of the reseller search: the revendas post type. */
export const RESELLER_POST_TYPE = 'revendas';

/** Label of each revenda: "Nome · RS Cidade" (state code in upper case). */
export const RESELLER_TEMPLATE =
	'[post_title] · [tax:estado:slug:uppercase] [tax:cidade]';
