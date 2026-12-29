<?php
/**
 * Abstract CSV exporter base class.
 *
 * @package Intercessor
 * @since   1.0.0
 */
declare(strict_types=1);

namespace Intercessor\Tools;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

use Intercessor\Http\Request;

/**
 * Abstract base class for all Intercessor CSV exporters.
 *
 * Defines the Template Method pattern for CSV generation: concrete subclasses
 * implement getFilename(), getHeaders(), and getRows(), while this class
 * handles all shared concerns — nonce verification, capability enforcement,
 * HTTP header emission, output buffer management, UTF-8 BOM injection, and
 * safe fputcsv streaming.
 *
 * Each exporter is paired with an admin_post_{action} handler registered by
 * Tools_Admin_Page::register(). The dispatch() method is the single entry point
 * called from that handler.
 *
 * @since   1.0.0
 * @package Intercessor
 */
abstract class Abstract_Exporter {

	// -------------------------------------------------------------------------
	// Subclass contract
	// -------------------------------------------------------------------------

	/**
	 * Return the CSV download filename (without directory path).
	 *
	 * Implementations should embed the current UTC date so downloads are
	 * distinguishable when saved locally, e.g. 'intercessor-requests-2025-01-01.csv'.
	 *
	 * @since  1.0.0
	 * @return string Filename used in the Content-Disposition HTTP header.
	 */
	abstract protected function get_filename(): string;

	/**
	 * Return the ordered list of column header labels for the CSV.
	 *
	 * The number of elements must match the number of values in each row
	 * returned by getRows().
	 *
	 * @since  1.0.0
	 * @return string[] Ordered column header labels.
	 */
	abstract protected function get_headers(): array;

	/** Yield scalar rows in the same column order as get_headers(). */
	abstract protected function get_rows_stream(): \Generator;

	// -------------------------------------------------------------------------
	// Nonce and capability helpers
	// -------------------------------------------------------------------------

	/**
	 * Return the WordPress nonce action string for this exporter.
	 *
	 * Derived from exportKey() by default. Subclasses may override to use
	 * a custom action string that does not follow the default pattern.
	 *
	 * @since  1.0.0
	 * @return string Nonce action string, e.g. 'intercessor_export_settings'.
	 */
	protected function nonce_action(): string {
		return 'intercessor_export_' . $this->export_key();
	}

	/**
	 * Return a short slug identifying this exporter, used in nonces and hooks.
	 *
	 * Derived automatically from the concrete class short name by stripping
	 * the 'Exporter' suffix and lower-casing the remainder. For example,
	 * SettingsExporter produces 'settings'.
	 *
	 * @since  1.0.0
	 * @return string Lower-case exporter slug.
	 */
	protected function export_key(): string {
		$bare = ( new \ReflectionClass( $this ) )->getShortName();
		return strtolower( str_replace( 'Exporter', '', $bare ) );
	}

	/**
	 * Return the WordPress capability required to run this export.
	 *
	 * Defaults to 'export_prayer_reports'. Override in a subclass to restrict
	 * a particular export to a different capability.
	 *
	 * @since  1.0.0
	 * @return string WordPress capability string.
	 */
	protected function required_capability(): string {
		return 'export_prayer_reports';
	}

	/**
	 * Whether the current user may include private prayer requests in an export.
	 *
	 * Exporters that write prayer request data check this and leave private
	 * requests out (or mask them) when it is false.
	 *
	 * @since  1.2.0
	 * @return bool True when the user has export_private_prayers.
	 */
	public static function can_export_private(): bool {
		return current_user_can( \Intercessor\Roles::CAP_EXPORT_PRIVATE );
	}

	// -------------------------------------------------------------------------
	// Public dispatch entry point
	// -------------------------------------------------------------------------

	/**
	 * Verify security, then stream the CSV file to the browser and exit.
	 *
	 * This is the single method called from the admin_post_{action} handler
	 * registered by ToolsAdminPage. It enforces the capability check and nonce
	 * verification before delegating to streamCsv(). Always calls exit after
	 * streaming to prevent WordPress from appending HTML.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function dispatch(): void {
		$this->check_capability();
		$this->verify_nonce();
		$this->stream_csv();
		exit;
	}

	// -------------------------------------------------------------------------
	// Security enforcement
	// -------------------------------------------------------------------------

	/**
	 * Halt with a 403 wp_die() if the current user lacks the required capability.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	private function check_capability(): void {
		if ( ! current_user_can( $this->required_capability() ) ) {
			wp_die(
				esc_html__( 'You do not have permission to export data.', 'intercessor' ),
				403
			);
		}
	}

	/**
	 * Halt with a 403 wp_die() if the posted nonce is absent or invalid.
	 *
	 * Reads '_wpnonce' from $_POST, sanitizes it, and verifies it against
	 * the action string returned by nonceAction().
	 *
	 * @since  1.0.0
	 * @return void
	 */
	private function verify_nonce(): void {
		$req = Request::capture();
		$req->require_nonce( $this->nonce_action() );
	}

	// -------------------------------------------------------------------------
	// CSV streaming
	// -------------------------------------------------------------------------

	/**
	 * Emit HTTP response headers and write the CSV data to the output buffer.
	 *
	 * Discards any existing PHP output buffer first to prevent BOM or
	 * whitespace corruption from theme output, debug bars, or error notices.
	 * Writes a UTF-8 BOM (0xEF 0xBB 0xBF) before the first row so that
	 * Microsoft Excel opens the file with correct character encoding.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	private function stream_csv(): void {
		// Prevent header corruption from prior output.
		if ( headers_sent() ) {
			wp_die( esc_html__( 'Cannot export CSV: headers already sent.', 'intercessor' ) );
		}

		while ( ob_get_level() > 0 ) {
			if ( ! ob_end_clean() ) {
				wp_die( esc_html__( 'Cannot export CSV: the output buffer could not be cleared.', 'intercessor' ) );
			}
		}

		$filename = sanitize_file_name( $this->get_filename() );

		nocache_headers();

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		try {
			$output = new \SplFileObject( 'php://output', 'w' );
		} catch ( \RuntimeException $exception ) {
			wp_die( esc_html__( 'Could not open output stream for CSV export.', 'intercessor' ) );
			return;
		}
		$this->write_csv( $output );
		exit;
	}

	/** Write directly to the response stream without buffering the export. */
	protected function write_csv( \SplFileObject $output ): void {
		// Excel UTF-8 BOM.
		if ( 3 !== $output->fwrite( "\xEF\xBB\xBF" ) || false === $output->fputcsv( $this->get_headers(), ',', '"', '' ) ) {
			throw new \RuntimeException( 'Could not write the CSV header.' );
		}
		foreach ( $this->get_rows_stream() as $row ) {
			if ( false === $output->fputcsv( array_map( array( self::class, 'neutralise_formula' ), $row ), ',', '"', '' ) ) {
				throw new \RuntimeException( 'Could not write a CSV row.' );
			}
		}
	}

	/**
	 * Stop a spreadsheet from treating a cell as a formula.
	 *
	 * Subjects, prayer content, names and notes are typed by visitors. Excel
	 * and LibreOffice evaluate any cell that starts with =, +, - or @ (or a
	 * tab or carriage return followed by one), so a submitted value such as
	 * =HYPERLINK(...) would run when a moderator opens the export. Prefixing
	 * an apostrophe makes the application show the text as typed. Numbers
	 * and other non-string values are returned unchanged.
	 *
	 * @since  1.1.3
	 * @param  mixed $value Cell value.
	 * @return mixed        The value, prefixed with an apostrophe when it could be read as a formula.
	 */
	public static function neutralise_formula( $value ) {
		if ( is_string( $value ) && 1 === preg_match( '/^(?:[\t\r\n]|[\p{Z}\p{C}\s]*[=+\-@＝＋－＠])/u', $value ) ) {
			return "'" . $value;
		}

		return $value;
	}

	/** Resolve only the account names required for a batch. */
	protected function get_usernames( array $user_ids ): array {
		global $wpdb;
		$user_ids = array_values( array_unique( array_filter( $user_ids ) ) );
		if ( ! $user_ids ) {
			return array();
		}
		$placeholders = implode( ', ', array_fill( 0, count( $user_ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Batch account lookup for a CSV export. Only generated placeholders are interpolated; values go through prepare().
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, user_login FROM %i WHERE ID IN ({$placeholders})",
				array_merge( array( $wpdb->users ), $user_ids )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Could not read accounts for a CSV batch.' );
		}
		return array_column( $rows, 'user_login', 'ID' );
	}

	// -------------------------------------------------------------------------
	// Form helpers
	// -------------------------------------------------------------------------

	/**
	 * Return the HTML for a hidden nonce input field for embedding in export forms.
	 *
	 * Passes $echo = false to wp_nonce_field() so the HTML is returned as a
	 * string rather than being printed. The template is responsible for echoing.
	 *
	 * @since  1.0.0
	 * @return string HTML <input type="hidden"> element with a fresh nonce value.
	 */
	public function nonce_field(): string {
		return wp_nonce_field( $this->nonce_action(), '_wpnonce', true, false );
	}

	/**
	 * Return a fresh nonce value string (not a full HTML field).
	 *
	 * Useful when embedding the nonce in JavaScript data attributes rather
	 * than an HTML form field.
	 *
	 * @since  1.0.0
	 * @return string Nonce value string.
	 */
	public function create_nonce(): string {
		return wp_create_nonce( $this->nonce_action() );
	}
}
