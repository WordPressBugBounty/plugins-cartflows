/**
 * Saves the checkout form in localStorage and restores it only for the visitor who typed it.
 * Shared by the checkout and optin templates.
 *
 * @since 3.4.0
 */
( function ( $ ) {
	const FORM_KEY = 'cartflows_checkout_form';
	const OWNER_KEY = 'cartflows_checkout_form_login';
	const FORM_SELECTOR = 'form.woocommerce-checkout #customer_details';
	const SECTIONS = [ 'billing', 'shipping' ];
	const ADDRESS_PARTS = [
		'country',
		'address_1',
		'address_2',
		'city',
		'postcode',
		'state',
	];
	const ADDRESS_FIELD =
		/^(billing|shipping)_(country|address_1|address_2|city|postcode|state)$/;

	const isStorageAvailable = function () {
		const test = 'test';
		try {
			localStorage.setItem( test, test );
			localStorage.removeItem( test );
			return true;
		} catch ( e ) {
			return false;
		}
	};

	const getOwner = function () {
		return cartflows_form_persistence.login_token || '';
	};

	const fixDutchAddressOrder = function () {
		const billing_country = $( '#billing_country' ).val();
		const billing_address = $( '#billing_address_1' ).val();

		if ( billing_country === 'NL' && billing_address ) {
			const match_billing = billing_address.match( /^(\d+\S*)\s+(.+)$/ );
			if ( match_billing ) {
				$( '#billing_address_1' ).val(
					match_billing[ 2 ] + ' ' + match_billing[ 1 ]
				);
			}
		}

		const shipping_country = $( '#shipping_country' ).val();
		const shipping_address = $( '#shipping_address_1' ).val();

		if ( shipping_country === 'NL' && shipping_address ) {
			const match_shipping =
				shipping_address.match( /^(\d+\S*)\s+(.+)$/ );
			if ( match_shipping ) {
				$( '#shipping_address_1' ).val(
					match_shipping[ 2 ] + ' ' + match_shipping[ 1 ]
				);
			}
		}
	};

	const store = function () {
		const fields = [];

		localStorage.removeItem( FORM_KEY );
		localStorage.setItem( OWNER_KEY, getOwner() );

		$( FORM_SELECTOR )
			.find(
				'input[type=text], select, input[type=email], input[type=tel]'
			)
			.each( function () {
				// A field with no name cannot be restored.
				if ( this.name ) {
					fields.push( { name: this.name, value: this.value } );
				}
			} );

		localStorage.setItem( FORM_KEY, JSON.stringify( fields ) );
	};

	const save = function () {
		// Fix the dutch address order before the values are stored, so the page and the copy match.
		fixDutchAddressOrder();
		store();
	};

	const getSavedFields = function () {
		try {
			const saved = JSON.parse( localStorage.getItem( FORM_KEY ) );

			return Array.isArray( saved )
				? saved.filter(
						( field ) =>
							field &&
							'string' === typeof field.name &&
							field.name
				  )
				: [];
		} catch ( e ) {
			// Drop data that is not valid JSON.
			localStorage.removeItem( FORM_KEY );
			return [];
		}
	};

	const findField = function ( name ) {
		// Match by property so a name like "foo[0]" cannot break the selector.
		return $( 'form.woocommerce-checkout [name]' ).filter( function () {
			return this.name === name;
		} );
	};

	const fillField = function ( field ) {
		const $field = findField( field.name );

		if ( $field.hasClass( 'select2-hidden-accessible' ) ) {
			$field.selectWoo( 'val', [ field.value ] );
		} else {
			$field.val( field.value );
		}
	};

	const normalizeEmail = function ( email ) {
		return String( email || '' )
			.trim()
			.toLowerCase();
	};

	const toText = function ( value ) {
		return null === value || undefined === value
			? ''
			: String( value ).trim();
	};

	/**
	 * Whether a field the guest saved may fill the form: it has text and the form leaves it empty.
	 * Address fields are not filled one by one, see getGuestAddress().
	 *
	 * @param {Object} field Field the guest saved.
	 * @return {boolean} True when the field may be filled.
	 */
	const canFillField = function ( field ) {
		return (
			'' !== toText( field.value ) && '' === findField( field.name ).val()
		);
	};

	/**
	 * Whether the page can show the country the guest picked, so the address is not left under another country.
	 *
	 * @param {string} section Billing or shipping.
	 * @param {Object} country The country field the guest saved, if any.
	 * @return {boolean} True when the page can show that country.
	 */
	const canShowCountry = function ( section, country ) {
		const $country = findField( section + '_country' );

		if ( ! $country.length ) {
			return true;
		}

		if ( ! country || '' === toText( country.value ) ) {
			return false;
		}

		if ( ! $country.is( 'select' ) ) {
			return $country.val() === country.value;
		}

		return (
			$country.find( 'option' ).filter( function () {
				return this.value === country.value;
			} ).length > 0
		);
	};

	/**
	 * Get the address the guest saved for a section, country first. It is one block of the guest's.
	 * It is kept only when the guest typed it, the account has none, and the page can show its country.
	 *
	 * @param {string} section Billing or shipping.
	 * @param {Array}  fields  Fields the guest saved.
	 * @return {Array} The fields to fill, or none.
	 */
	const getGuestAddress = function ( section, fields ) {
		const saved = ( part ) =>
			fields.find( ( item ) => item.name === section + '_' + part );
		const hasStreet =
			undefined !== findField( section + '_address_1' ).val();
		const anchors = hasStreet
			? [ 'address_1' ]
			: [ 'address_2', 'city', 'postcode' ];
		const accountHasAddress = anchors.some(
			( part ) => '' !== toText( findField( section + '_' + part ).val() )
		);
		const guestTypedAddress = anchors.some(
			( part ) => saved( part ) && '' !== toText( saved( part ).value )
		);

		if (
			accountHasAddress ||
			! guestTypedAddress ||
			! canShowCountry( section, saved( 'country' ) )
		) {
			return [];
		}

		return ADDRESS_PARTS.map( saved ).filter( Boolean );
	};

	/**
	 * Fill an address block, and tell the checkout when the country changes so the state list and totals follow.
	 *
	 * @param {Array} address Fields from getGuestAddress(), country first.
	 */
	const fillAddress = function ( address ) {
		address.forEach( ( field ) => {
			// A hidden field is fixed by the store, like the state of a country with no states.
			if ( findField( field.name ).is( '[type=hidden]' ) ) {
				return;
			}

			const before = findField( field.name ).val();

			fillField( field );

			if (
				/_country$/.test( field.name ) &&
				before !== findField( field.name ).val()
			) {
				findField( field.name ).trigger( 'change' );
			}
		} );
	};

	/**
	 * After a guest logs in, keep what they typed in the fields the account leaves empty.
	 * Only when the guest typed the account's email, so another visitor's details are never kept.
	 *
	 * @param {Array} fields Fields the guest saved.
	 * @return {boolean} True when at least one field was filled.
	 */
	const keepGuestFields = function ( fields ) {
		const guestEmail = fields.find(
			( field ) => 'billing_email' === field.name
		);
		const accountEmail = normalizeEmail( $( '#billing_email' ).val() );

		if (
			! guestEmail ||
			'' === accountEmail ||
			normalizeEmail( guestEmail.value ) !== accountEmail
		) {
			return false;
		}

		const others = fields.filter(
			( field ) =>
				! ADDRESS_FIELD.test( field.name ) && canFillField( field )
		);
		const addresses = SECTIONS.map( ( section ) =>
			getGuestAddress( section, fields )
		);

		others.forEach( fillField );
		addresses.forEach( fillAddress );

		return (
			others.length > 0 || addresses.some( ( list ) => list.length > 0 )
		);
	};

	/**
	 * Whether PHP pre-fills the form from the URL: the feature is on and a billing or shipping param has a value.
	 *
	 * @return {boolean} True when the URL pre-fills the form.
	 */
	const hasUrlPrefill = function () {
		if ( 'yes' !== cartflows_form_persistence.url_prefill ) {
			return false;
		}

		return Array.from( new URLSearchParams( window.location.search ) ).some(
			( [ key, value ] ) =>
				'' !== value.trim() &&
				( key.startsWith( 'billing_' ) ||
					key.startsWith( 'shipping_' ) )
		);
	};

	const restore = function () {
		// Values pre-filled from the URL win over a saved copy.
		if ( hasUrlPrefill() ) {
			return;
		}

		const savedOwner = localStorage.getItem( OWNER_KEY );

		// Drop a form saved by another visitor, or with no owner tag (saved before the tag existed).
		if ( savedOwner !== getOwner() ) {
			const isGuestLogin = '' === savedOwner && '' !== getOwner();
			const guestFields = isGuestLogin ? getSavedFields() : [];

			localStorage.removeItem( FORM_KEY );
			localStorage.removeItem( OWNER_KEY );

			// Store the kept details under the customer's token.
			if ( keepGuestFields( guestFields ) ) {
				store();
			}

			return;
		}

		getSavedFields().forEach( fillField );
	};

	/**
	 * Restore the saved form, then save it again on every field change.
	 */
	const init = function () {
		if (
			'undefined' === typeof cartflows_form_persistence ||
			'yes' !== cartflows_form_persistence.allow_persistence
		) {
			return;
		}

		if ( false === isStorageAvailable() ) {
			return;
		}

		// Without a checkout form (the block editor) there is nothing to restore, and the saved copy stays.
		if ( ! $( 'form.woocommerce-checkout' ).length ) {
			return;
		}

		restore();

		$( FORM_SELECTOR + ' input, ' + FORM_SELECTOR + ' select' ).on(
			'change',
			save
		);
	};

	// Start on its own, so script order or an error in the template cannot skip it.
	$( init );
} )( jQuery );
