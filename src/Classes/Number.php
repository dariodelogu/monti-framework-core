<?php
	namespace App\Classes;

	use Brick\Math\BigDecimal;
	use Brick\Math\RoundingMode;

	/**
	 * Amounts are exact decimals, stored as DECIMAL(10,5), never floating point numbers.
	 * A column is read as a string: sums and comparisons go through BigDecimal.
	 */
	class Number {

		/**
		 * The value of a column, zero if empty.
		 */
		public static function of(BigDecimal|string|int|null $amount): BigDecimal {
			return BigDecimal::of($amount ?? 0);
		}

		/**
		 * @param string $input A numeric text, e.g. "12.5"
		 */
		public static function parse(string $input): BigDecimal {
			if(!is_numeric(trim($input))) {
				throw new \InvalidArgumentException("Not a valid amount");
			}
			return self::of(trim($input));
		}

		/**
		 * @param iterable $amounts The amounts, or the rows which contain them
		 * @param string|null $key Where the amount is in each row: $row[$key] or $row->$key
		 */
		public static function sum(iterable $amounts, ?string $key = null): BigDecimal {
			if($key !== null) {
				$amounts = collect($amounts)->pluck($key);
			}
			$total = BigDecimal::zero();
			foreach($amounts as $amount) {
				$total = $total->plus(self::of($amount));
			}
			return $total;
		}

		/**
		 * @return string E.g. "12.50", to fill a number input
		 */
		public static function toInput(BigDecimal|string|int|null $amount): string {
			if($amount === null) {
				return "";
			}
			return (string)self::of($amount)->toScale(2, RoundingMode::HalfUp);
		}

		public static function formatMoney(BigDecimal|string|int|null $amount, string $currency = "€"): string {
			return str_replace(".", ",", self::toInput($amount ?? 0)) . " " . $currency;
		}
	}
