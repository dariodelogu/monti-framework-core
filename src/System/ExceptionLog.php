<?php
	namespace App\System;

	/**
	 * What of an exception goes in the log. The log must not hold the data of the users:
	 * the messages of the database errors and the arguments of the calls can contain them.
	 */
	class ExceptionLog {

		/**
		 * The message of the exception, without the data of the users for the database errors.
		 *
		 * @param      \Throwable  $exception
		 *
		 * @return     string
		 */
		public static function message(\Throwable $exception): string {
			if($exception instanceof \PDOException) {
				return self::databaseMessage($exception);
			}
			return $exception->getMessage();
		}

		/**
		 * The stack trace without the arguments of the calls.
		 *
		 * @param      \Throwable  $exception
		 *
		 * @return     string
		 */
		public static function trace(\Throwable $exception): string {
			$lines = [];
			foreach($exception->getTrace() as $index => $call) {
				//the calls made by PHP itself have no file
				$location = "[internal function]";
				if(isset($call["file"])) {
					$location = $call["file"] . "(" . $call["line"] . ")";
				}

				//with the class when it is a method
				$function_name = $call["function"];
				if(isset($call["class"])) {
					$function_name = $call["class"] . $call["type"] . $function_name;
				}

				$lines[] = "#" . $index . " " . $location . ": " . $function_name . "()";
			}
			return implode("\n", $lines);
		}

		/**
		 * Only the codes and the query with its placeholders: the message of the database can repeat the values.
		 */
		private static function databaseMessage(\PDOException $exception): string {
			$sql_state = $exception->getCode();
			if(isset($exception->errorInfo[0])) {
				$sql_state = $exception->errorInfo[0];
			}

			$message = get_class($exception) . ": SQLSTATE[" . $sql_state . "]";

			if(isset($exception->errorInfo[1])) {
				$message .= " driver code " . $exception->errorInfo[1];
			}

			if($exception instanceof \Illuminate\Database\QueryException) {
				$message .= ", connection " . $exception->getConnectionName();
				$message .= ", SQL: " . $exception->getSql();
			}

			return $message;
		}
	}
