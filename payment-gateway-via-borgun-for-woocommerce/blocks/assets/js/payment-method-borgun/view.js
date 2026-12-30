/**
 * External dependencies
 */
import { registerPaymentMethod } from '@woocommerce/blocks-registry';
import { __ } from '@wordpress/i18n';
import { getPaymentMethodData } from '@woocommerce/settings';
import { decodeEntities } from '@wordpress/html-entities';
import { createElement } from '@wordpress/element';

// Written with createElement() instead of JSX on purpose. The build turns JSX into calls to
// react/jsx-runtime, and WordPress only provides that as a shared script from 6.6 on; before
// that the build had to bundle its own copy, which Plugin Check rejects (it will break with
// React 19). createElement() comes from wp-element, which every supported WordPress has.

const settings = getPaymentMethodData( 'borgun', {} );
const defaultLabel = __( 'Teya', 'payment-gateway-via-borgun-for-woocommerce' );
const label = decodeEntities( settings?.title || '' ) || defaultLabel;
const logoUrl = settings?.logoUrl;

/**
 * Content component
 */
const Content = () => {
	return decodeEntities( settings.description || '' );
};

/**
 * Logo component
 */
function Logo() {
	return createElement(
		'div',
		{ className: 'wc-borgun-payment-gateway-block-checkout-logo' },
		createElement( 'img', { src: logoUrl, alt: label } )
	);
}

/**
 * Label component
 *
 * @param {*} props Props from payment API.
 */
const Label = ( props ) => {
	const { PaymentMethodLabel } = props.components;
	// Keys, because this is a list of two elements.
	return [
		createElement( PaymentMethodLabel, { key: 'label', text: label } ),
		createElement( Logo, { key: 'logo' } ),
	];
};

/**
 * Teya payment method config object.
 */
const BorgunPaymentMethod = {
	name: 'borgun',
	label: createElement( Label ),
	content: createElement( Content ),
	edit: createElement( Content ),
	canMakePayment: () => true,
	ariaLabel: label,
	supports: {
		features: settings?.supports ?? [],
	},
};

registerPaymentMethod( BorgunPaymentMethod );