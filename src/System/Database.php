<?php
	namespace App\System;

	use Illuminate\Database\Capsule\Manager as Capsule;
	use Illuminate\Events\Dispatcher;
	use Illuminate\Container\Container;

	class Database {

		/**
		 * @var        \Illuminate\Database\Capsule\Manager|null  ORM instance
		 */
		public static $orm = null;

		/**
		 * Get the ORM instance.
		 *
		 * @return     \Illuminate\Database\Capsule\Manager
		 */
		public static function orm() {
			if(is_null(self::$orm)) {
				$orm = new Capsule;
				// Set the event dispatcher used by Eloquent models... (optional)
				$orm->setEventDispatcher(new Dispatcher(new Container));
				// Make this Capsule instance available globally via static methods... (optional)
				$orm->setAsGlobal();
				// Setup the Eloquent ORM... (optional; unless you've used setEventDispatcher())
				$orm->bootEloquent();
				self::$orm = $orm;
				self::registerQueryMacros();
			}
			return self::$orm;
		}
		
		/**
		 * Adds to the query builder the methods that Eloquent does not have.
		 * They work on Eloquent queries too.
		 *
		 * whereWord and orWhereWord keep the rows where the column has the text as a
		 * whole word, case insensitive.
		 *
		 * @example
		 * User::whereWord("name", "mario")->orWhereWord("surname", "mario")->get();
		 *
		 * @return     void
		 */
		private static function registerQueryMacros() {
			\Illuminate\Database\Query\Builder::macro("whereWord", function(string $column, string $term, string $boolean = "and") {
				$connection = $this->getConnection();
				$quoted_term = preg_quote($term);

				//every database writes regular expressions in its own way
				if($connection->getDriverName() === "pgsql") {
					//the cast allows the search on columns that are not text
					$wrapped_column = $this->getGrammar()->wrap($column);
					return $this->whereRaw($wrapped_column . "::text ~* ?", [
						"\\y" . $quoted_term . "\\y"
					], $boolean);
				}
				if($connection->getDriverName() === "sqlite") {
					//SQLite has the REGEXP operator but not the function behind it
					$connection->getPdo()->sqliteCreateFunction("regexp", function($pattern, $value) {
						return preg_match("#" . $pattern . "#iu", (string)$value);
					}, 2);
				}
				return $this->where($column, "REGEXP", "\\b" . $quoted_term . "\\b", $boolean);
			});

			\Illuminate\Database\Query\Builder::macro("orWhereWord", function(string $column, string $term) {
				return $this->whereWord($column, $term, "or");
			});
		}

		/**
		 * Determines if a connection is defined in the ORM.
		 *
		 * @param      string  $name   The connection name
		 *
		 * @return     bool    True if connection is defined, False otherwise.
		 */
		public static function hasConnection(string $name) {
			try {
				self::orm()->getConnection($name);
			}
			catch(\Throwable) {
				return false;
			}
			return true;
		}

		/**
		 * Determines if table exists. Alias of the hasTable method of the schema
		 * builder, so the prefix of the connection is added to the name.
		 *
		 * @param      string  $table       The table name
		 * @param      string  $connection  The database connection to use
		 *
		 * @return     bool    True if table exists, False otherwise.
		 */
		public static function tableExists($table, $connection = "default") : bool {
			return self::orm()->schema($connection)->hasTable($table);
		}

		/**
		 * Starts and wraps the code inside a database transaction.
		 * NOTE: Requires a compatible storage engine.
		 * $closure must return true on success: any other return value, or a thrown
		 * exception, rolls back everything the closure did within the transaction.
		 * $closure will have the transaction stdClass as first argument
		 *
		 * @example
		 * \App\System\Database::tansaction(function($transaction) {\
		 *     ...\
		 * });
		 *
		 * @param      \closure  $closure     The closure containing the code to wrap inside transacion
		 * @param      string    $connection  The ORM database connection
		 *
		 * @return     mixed
		 */
		public static function transaction(\closure $closure, string $connection = "default") {
			$transaction = new \stdClass();
			$transaction->result = false;
			$transaction->error = null;

			//not the closure based transaction() of Eloquent: after an explicit rollback it would commit the outer one
			$database_connection = self::orm()->connection($connection);
			$database_connection->beginTransaction();
			try {
				$transaction->result = $closure($transaction) === true;
			}
			catch(\Throwable $t) {
				$transaction->error = $t;
			}

			if($transaction->result) {
				$database_connection->commit();
			}
			else {
				//the closure returned something other than true, or threw
				$database_connection->rollBack();
			}
			return $transaction;
		}

		/**
		 * Allows you to call the ORM's static methods through the Database class
		 * 
		 * @example
		 * \App\System\Database::table(...)->...;\
		 * \App\System\Database::addConnection(array $config, string $connection_name);\
		 * \App\System\Database::connection(...);
		 * \App\System\Database::raw(...);\
		 * \App\System\Database::schema()->hasTable(...);
		 *
		 * @param      string  $name       The method name
		 * @param      array   $arguments  The method arguments
		 *
		 * @return     mixed
		 */
		public static function __callStatic(string $name, array $arguments) {
			if(self::hasConnection("default")) {
				self::orm()->getDatabaseManager()->setDefaultConnection("default");
			}
			if(method_exists(self::orm(), $name)) {
				return self::orm()->$name(...$arguments);
			}
			//everything else goes to the default connection, errors included
			$default_connection = self::orm()->getDatabaseManager()->getDefaultConnection();
			return self::orm()->getConnection($default_connection)->$name(...$arguments);
		}
	}