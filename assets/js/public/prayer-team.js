( function () {
	'use strict';

	const config = window.intercessorTeam;
	if ( ! config || ! config.nonce || ! config.ajaxUrl ) {
		return;
	}
	const text = config.i18n;
	const number = new Intl.NumberFormat( document.documentElement.lang || undefined );

	document.querySelectorAll( '.intercessor-team' ).forEach( function ( team ) {
		const live = team.querySelector( '.intercessor-team__live' );
		let announcement;
		function announce( message ) {
			live.textContent = '';
			window.clearTimeout( announcement );
			announcement = window.setTimeout( function () {
				live.textContent = message;
			}, 50 );
		}

		team.querySelectorAll( '.intercessor-team-pray' ).forEach( function ( button ) {
			button.disabled = false;
			button.addEventListener( 'click', async function () {
				const label = button.querySelector( '.intercessor-team-pray__label' );
				const original = label.textContent;
				button.disabled = true;
				button.setAttribute( 'aria-busy', 'true' );
				label.textContent = text.praying;

				try {
					const body = new FormData();
					body.set( 'action', config.action );
					body.set( 'nonce', config.nonce );
					body.set( 'request_id', button.dataset.requestId );
					const response = await fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body } );
					const result = await response.json();
					if ( ! response.ok || ! result.success ) {
						label.textContent = original;
						announce( result.data?.message || text.error );
						return;
					}

					const item = button.closest( '.intercessor-team__item' );
					const total = Number( result.data.total );
					item.querySelector( '.intercessor-team__count' ).textContent = total === 1
						? text.one : text.many.replace( '%d', number.format( total ) );
					label.textContent = text.again;
					button.classList.add( 'is-prayed' );
					if ( ! item.querySelector( '.intercessor-team__you' ) ) {
						const indicator = document.createElement( 'span' );
						indicator.className = 'intercessor-team__you';
						indicator.textContent = text.today;
						button.parentNode.appendChild( indicator );
					}
					announce( text.thanks );
				} catch ( error ) {
					label.textContent = original;
					announce( text.error );
				} finally {
					button.disabled = false;
					button.removeAttribute( 'aria-busy' );
				}
			} );
		} );
	} );
}() );
