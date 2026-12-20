document.querySelectorAll( '[data-intercessor-form]' ).forEach( function ( wrap ) {
	'use strict';

	const form   = wrap.querySelector( '.intercessor-form' );
	const msgs   = wrap.querySelector( '.intercessor-form-messages' );
	const config = window.intercessorForm      || {};
	const rc     = window.intercessorRecaptcha || {};
	const labels = config.messages || {};
	const btn    = form && form.querySelector( '.intercessor-submit' );
	if ( ! btn || ! msgs || ! config.ajaxUrl ) return;
	msgs.tabIndex = -1;

	const captchaWidget = form.querySelector( '.intercessor-recaptcha-widget' );
	let captchaId;
	if ( captchaWidget ) {
		const renderCaptcha = function () {
			if ( typeof grecaptcha !== 'undefined' ) {
				grecaptcha.ready( function () {
					captchaId = grecaptcha.render( captchaWidget, { sitekey: captchaWidget.dataset.sitekey } );
				} );
			}
		};
		if ( typeof grecaptcha === 'undefined' ) {
			window.addEventListener( 'load', renderCaptcha, { once: true } );
		} else {
			renderCaptcha();
		}
	}

	// ── Registration fieldset toggle ──────────────────────────────────────
	// Declared at outer scope so the submit handler's success branch can also
	// collapse the panel after a successful submission.
	const createChk = form.querySelector( '[name="create_account"]' );
	const regFields = form.querySelector( '[data-intercessor-register-fields]' );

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
		const notice = document.createElement( 'div' );
		notice.className = 'intercessor-alert intercessor-alert--' + type;
		notice.textContent = text;
		msgs.textContent = '';
		msgs.appendChild( notice );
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
		title.tabIndex = -1;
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
		title.focus();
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

		if ( btn.disabled ) return;
		btn.disabled = true;
		msgs.textContent = '';

		const data = new FormData( form );
		data.set( 'action', config.action || 'intercessor_submit_request' );

		try {
			if ( config.recaptchaActive && config.recaptchaV === 'v3' ) {
				data.set( 'g-recaptcha-response', await getV3Token() );
			}
			const res  = await fetch( config.ajaxUrl, {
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
				showMessage( json.data.message, 'success' );
				if ( json.data.receipt_code ) {
					showReceipt( json.data.receipt_code, json.data.manage_url || '' );
				} else {
					msgs.focus();
				}
			} else {
				showMessage(
					( json.data && json.data.message ) || labels.error || 'An error occurred.',
					'error'
				);
				msgs.focus();
			}
		} catch ( err ) {
			showMessage( labels.networkError || 'Network error. Please try again.', 'error' );
			msgs.focus();
		} finally {
			btn.disabled = false;
			if ( captchaId !== undefined ) grecaptcha.reset( captchaId );
		}
	} );
	btn.disabled = false;
} );
