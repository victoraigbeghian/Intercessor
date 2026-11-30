( function () {
	'use strict';

	const wrap   = document.querySelector( '[data-intercessor-form]' );
	if ( ! wrap ) return;

	const form   = wrap.querySelector( '.intercessor-form' );
	const msgs   = wrap.querySelector( '.intercessor-form-messages' );
	const config = window.intercessorForm      || {};
	const rc     = window.intercessorRecaptcha || {};
	const labels = config.messages || {};

	// ── Registration fieldset toggle ──────────────────────────────────────
	// Declared at outer scope so the submit handler's success branch can also
	// collapse the panel after a successful submission.
	const createChk = form ? form.querySelector( '#intercessor-create-account' ) : null;
	const regFields = form ? form.querySelector( '#intercessor-register-fields' ) : null;

	if ( createChk && regFields ) {
		const usernameInput  = regFields.querySelector( '[name="username"]' );

		function toggleRegFields( open ) {
			regFields.hidden = ! open;
			regFields.setAttribute( 'aria-hidden', open ? 'false' : 'true' );
			createChk.setAttribute( 'aria-expanded', open ? 'true' : 'false' );

			if ( usernameInput ) usernameInput.required = open;
		}

		toggleRegFields( false );

		createChk.addEventListener( 'change', function () {
			toggleRegFields( this.checked );
			if ( this.checked && usernameInput ) usernameInput.focus();
		} );
	}

	function showMessage( text, type ) {
		msgs.innerHTML = '<div class="intercessor-alert intercessor-alert--' + type + '">' +
			text.replace( /</g, '&lt;' ) + '</div>';
	}

	/**
	 * Show a guest's receipt code once, with a Copy button (1.2.0).
	 * Built with textContent so nothing from the response is parsed as HTML.
	 */
	function showReceipt( code, manageUrl ) {
		const box = document.createElement( 'div' );
		box.className = 'intercessor-receipt';

		const title = document.createElement( 'p' );
		title.className = 'intercessor-receipt__title';
		title.textContent = labels.receiptTitle || 'Your receipt code';

		const row = document.createElement( 'div' );
		row.className = 'intercessor-receipt__row';

		const field = document.createElement( 'input' );
		field.type = 'text';
		field.readOnly = true;
		field.value = code;
		field.className = 'intercessor-receipt__code';
		field.setAttribute( 'aria-label', labels.receiptTitle || 'Your receipt code' );
		field.addEventListener( 'focus', function () { this.select(); } );

		const copy = document.createElement( 'button' );
		copy.type = 'button';
		copy.className = 'intercessor-receipt__copy';
		copy.textContent = labels.copy || 'Copy';
		copy.addEventListener( 'click', function () {
			const done = function () { copy.textContent = labels.copied || 'Copied'; };
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( code ).then( done, function () { field.select(); } );
			} else {
				field.select();
			}
		} );

		row.appendChild( field );
		row.appendChild( copy );

		const help = document.createElement( 'p' );
		help.className = 'intercessor-receipt__help';
		help.textContent = labels.receiptHelp || 'Save this code to view, change or withdraw your request. It will not be shown again.';

		box.appendChild( title );
		box.appendChild( row );
		box.appendChild( help );

		if ( manageUrl ) {
			const link = document.createElement( 'a' );
			link.href = manageUrl;
			link.textContent = labels.manageLink || 'Manage your request';
			box.appendChild( link );
		}

		msgs.appendChild( box );
	}

	/**
	 * Obtain a reCAPTCHA v3 token asynchronously.
	 * Returns a Promise that resolves to the token string.
	 */
	function getV3Token() {
		return new Promise( function ( resolve ) {
			if ( typeof grecaptcha === 'undefined' || typeof grecaptcha.execute === 'undefined' ) {
				resolve( '' );
				return;
			}
			grecaptcha.ready( function () {
				grecaptcha.execute( rc.siteKey || '', { action: rc.action || 'submit' } )
					.then( resolve )
					.catch( function () { resolve( '' ); } );
			} );
		} );
	}

	form.addEventListener( 'submit', async function ( e ) {
		e.preventDefault();

		const btn = form.querySelector( '.intercessor-submit' );
		btn.disabled = true;
		msgs.innerHTML = '';

		const data = new FormData( form );
		data.append( 'action', config.action || 'intercessor_submit_request' );
		data.append( 'nonce',  config.nonce  || '' );

		// Inject reCAPTCHA v3 token before submitting.
		if ( config.recaptchaActive && config.recaptchaV === 'v3' ) {
			const token = await getV3Token();
			data.set( 'g-recaptcha-response', token );
		}

		try {
			const res  = await fetch( config.ajaxUrl || '/wp-admin/admin-ajax.php', {
				method : 'POST',
				body   : data,
			} );
			const json = await res.json();

			if ( json.success ) {
				form.reset();
				// Collapse the registration panel after reset.
				if ( createChk && regFields ) {
					createChk.checked = false;
					createChk.dispatchEvent( new Event( 'change' ) );
				}
				// Reset reCAPTCHA v2 widget so it can be used again.
				if ( config.recaptchaActive && config.recaptchaV === 'v2' &&
					 typeof grecaptcha !== 'undefined' ) {
					grecaptcha.reset();
				}
				showMessage( json.data.message, 'success' );
				if ( json.data.receipt_code ) {
					showReceipt( json.data.receipt_code, json.data.manage_url || '' );
				}
			} else {
				showMessage(
					( json.data && json.data.message ) || labels.error || 'An error occurred.',
					'error'
				);
			}
		} catch ( err ) {
			showMessage( labels.networkError || 'Network error. Please try again.', 'error' );
		} finally {
			btn.disabled = false;
		}
	} );
} () );
