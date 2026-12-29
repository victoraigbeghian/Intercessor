<?php
/**
 * Unit tests for transactional writes introduced in Intercessor 1.3.0.
 *
 * @package Intercessor\Tests
 */

declare(strict_types=1);
namespace Intercessor\Tests\Unit\Database;

use Intercessor\Database\Transaction;
use LogicException;
use PHPUnit\Framework\TestCase;

final class TransactionTest extends TestCase {
	private ?object $previous_database;
	private object $database;

	protected function setUp(): void {
		parent::setUp();

		$this->previous_database = $GLOBALS['wpdb'] ?? null;
		$this->database = new class( wp_unique_id( 'test_' ) . '_' ) {
			public array $transactional_tables = array();
			public array $queries = array();
			public array $query_results = array();
			public bool $errors_suppressed = false;

			public function __construct( public string $prefix ) {
				$this->transactional_tables = array( $prefix . 'intercessor_prayer_requests' );
			}

			public function prepare( string $sql, array|string $table_names ): string {
				if ( is_string( $table_names ) ) {
					return str_replace( '%i', '`' . $table_names . '`', $sql );
				}
				return str_replace( '%s', $table_names[0], $sql );
			}

			public function get_col( string $sql ): array {
				return $this->transactional_tables;
			}

			public function suppress_errors( bool $suppress ): bool {
				$previous = $this->errors_suppressed;
				$this->errors_suppressed = $suppress;
				return $previous;
			}

			public function query( string $sql ): int|false {
				$this->queries[] = $sql;
				if ( empty( $this->query_results ) ) {
					throw new LogicException( 'Unexpected transaction statement.' );
				}
				return array_shift( $this->query_results );
			}
		};
		$GLOBALS['wpdb'] = $this->database;
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->previous_database;
		parent::tearDown();
	}

	public function test_standalone_success_commits_and_returns_the_write_result(): void {
		$this->database->query_results = array( 0, false, 0, 0 );

		$result = Transaction::run( array( 'prayer_requests' ), static fn(): int => 2 );

		$this->assertSame( 2, $result );
		$this->assertSame( array( 'START TRANSACTION', 'COMMIT' ), array_slice( $this->database->queries, 2 ) );
		$this->assertFalse( $this->database->errors_suppressed );
	}

	public function test_nested_failure_rolls_back_to_its_savepoint_and_leaves_the_outer_transaction_open(): void {
		$this->database->query_results = array( 0, 0, 0, 0, 0 );

		$result = Transaction::run( array( 'prayer_requests' ), static fn(): bool => false );

		$this->assertFalse( $result );
		$begin = $this->database->queries[0];
		$this->assertMatchesRegularExpression( '/^SAVEPOINT `intercessor_write_[0-9]+`$/', $begin );
		$savepoint = substr( $begin, strlen( 'SAVEPOINT ' ) );
		$this->assertSame(
			array( $begin, "RELEASE SAVEPOINT $savepoint", $begin, "ROLLBACK TO SAVEPOINT $savepoint", "RELEASE SAVEPOINT $savepoint" ),
			$this->database->queries
		);
	}

	public function test_nested_success_releases_only_the_inner_savepoint(): void {
		$this->database->query_results = array( 0, 0, 0, 0 );
		$this->assertSame( 9, Transaction::run( array( 'prayer_requests' ), static fn(): int => 9 ) );
		$begin = $this->database->queries[0];
		$end   = 'RELEASE ' . $begin;
		$this->assertSame( array( $begin, $end, $begin, $end ), $this->database->queries );
		$this->assertFalse( $this->database->errors_suppressed );
	}

	public function test_commit_failure_rolls_back_and_reports_failure(): void {
		$this->database->query_results = array( 0, false, 0, false, 0 );

		$result = Transaction::run( array( 'prayer_requests' ), static fn(): bool => true );

		$this->assertFalse( $result );
		$this->assertSame( array( 'START TRANSACTION', 'COMMIT', 'ROLLBACK' ), array_slice( $this->database->queries, 2 ) );
	}

	public function test_a_table_without_rollback_support_prevents_the_write(): void {
		$this->database->transactional_tables = array();
		$operation = function (): bool {
			$this->fail( 'The operation ran without transactional storage.' );
		};

		$this->assertFalse( Transaction::run( array( 'prayer_requests' ), $operation ) );
		$this->assertSame( array(), $this->database->queries );
	}
}
