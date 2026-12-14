<?php

	/**
	 * @param      mixed  ...$args  Arguments of \App\System\Validator\Validator: data and rules
	 * @return     \App\System\Validator\Validator
	 */
	function validator(...$args) {
		return new \App\System\Validator\Validator(...$args);
	}