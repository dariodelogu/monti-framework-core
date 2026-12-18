<?php
	namespace App\Classes;

	class MontiTable {

		private \Illuminate\Database\Eloquent\Builder $query;
		/**
		 * @var        array  Database column of every cell
		 */
		private array $columns = [];
		/**
		 * @var        array  Order used when the request has none
		 */
		private array $default_order = [];
		private array $custom_searches = [];
		private array $ignore_search_columns = [];
		private array $parsed_rows = [];
		private ?int $count_value = null;
		private string $search_type = "substring";

		/**
		 * Number of rows, set by countRows(). It includes the search.
		 *
		 * @var int
		 */
		public int $total = 0;
		/**
		 * Number of rows that match the search, set by countRows().
		 *
		 * @var int
		 */
		public int $filtered = 0;

		/**
		 * @param \Illuminate\Database\Eloquent\Builder $query   The base query, with its joins and conditions.
		 * @param \App\System\Http\ServerRequest         $request The request sent by the table.
		 */
		public function __construct(
			\Illuminate\Database\Eloquent\Builder $query,
			private readonly \App\System\Http\ServerRequest $request
		) {
			$this->query = $query;
		}

		/**
		 * Sets the database column of every cell of the table, used to order and to search.
		 *
		 * Without parsed rows the same columns are also the content of the cells.
		 *
		 * @param array $columns One column for each cell, in the order of the cells. An empty string
		 *                       for a cell that can not be ordered nor searched.
		 *
		 * @return void
		 */
		public function setColumnsOrder(array $columns) {
			$this->columns = $columns;
		}

		/**
		 * Sets the ordering used when the request does not ask for a valid one.
		 *
		 * @param array|\Illuminate\Support\Collection $default_order Column as key and direction as value, or a
		 *                                                             collection of objects with the properties
		 *                                                             "name" and "direction". Columns with an
		 *                                                             empty direction are skipped.
		 *
		 * @return void
		 */
		public function setDefaultOrder(array|\Illuminate\Support\Collection $default_order) {
			if($default_order instanceof \Illuminate\Support\Collection) {
				$default_order = $default_order->pluck("direction", "name")->all();
			}
			//columns without a direction are not ordered
			$this->default_order = array_filter($default_order);
		}

		/**
		 * Excludes some columns from the search, without removing their ordering.
		 *
		 * Every call replaces the previous list.
		 *
		 * @param array $columns Columns as written in setColumnsOrder().
		 *
		 * @return void
		 */
		public function ignoreSearchOn(array $columns) {
			$this->ignore_search_columns = $columns;
		}

		/**
		 * Adds a clause to the search, for example on a related table.
		 *
		 * The clause is applied only when there is a searched text, together with the ones of the columns: use "or" methods such as orWhere() and orWhereHas().
		 *
		 * @param \Closure $closure Receives the search query and the searched text.
		 *
		 * @return void
		 */
		public function addSearchClause(\Closure $closure) {
			$this->custom_searches[] = $closure;
		}

		/**
		 * Sets how the text is searched in the columns. Other values are ignored.
		 *
		 * @param string $search_type "substring" (default) finds the text anywhere, "strict" only as whole words.
		 *
		 * @return void
		 */
		public function searchType(string $search_type) {
			if(in_array($search_type, ["substring", "strict"])) {
				$this->search_type = $search_type;
			}
		}

		/**
		 * Returns the base query, without the ordering, the search and the pagination of the request.
		 *
		 * @return \Illuminate\Database\Eloquent\Builder
		 */
		public function model() {
			return $this->query;
		}

		/**
		 * Replaces the base query.
		 *
		 * @param \Illuminate\Database\Eloquent\Builder $query The new base query.
		 *
		 * @return void
		 */
		public function updateModel(\Illuminate\Database\Eloquent\Builder $query) {
			$this->query = $query;
		}

		/**
		 * Returns a copy of the base query with the ordering and the search of the request,
		 * without the pagination. Useful to read all the matching rows, for example to sum them.
		 *
		 * @return \Illuminate\Database\Eloquent\Builder
		 */
		public function build() {
			$query = clone $this->query;
			foreach($this->getOrder() as $column => $direction) {
				$query->orderBy($column, $direction);
			}
			$this->applySearch($query);
			return $query;
		}

		/**
		 * Replaces the standard count with a custom one. The closure is called immediately, so call this method after ignoreSearchOn(), addSearchClause() and searchType().
		 *
		 * @param \Closure $closure Receives a copy of the base query with the search and returns the number of rows.
		 *
		 * @return void
		 */
		public function setCount(\Closure $closure) {
			$query = clone $this->query;
			$this->applySearch($query);
			$this->count_value = $closure($query);
		}

		/**
		 * Sets the number of rows, when it is already known.
		 *
		 * @param int $count Number of rows that match the search.
		 *
		 * @return void
		 */
		public function setCountRaw(int $count) {
			$this->count_value = $count;
		}

		/**
		 * Returns the models of the requested page, or all of them without a "length" in the request.
		 *
		 * @return \Illuminate\Database\Eloquent\Collection
		 */
		public function getRows() {
			$query = $this->build();
			$length = (int)$this->request->input("length");
			if($length > 0) {
				$query->skip(max(0, (int)$this->request->input("offset")))->take($length);
			}
			return $query->get();
		}

		/**
		 * Counts the rows that match the search and stores the result in $total and $filtered.
		 *
		 * A count set with setCount() or setCountRaw() is used as it is.
		 *
		 * @return int
		 */
		public function countRows() : int {
			$count = $this->count_value;
			if(is_null($count)) {
				$query = clone $this->query;
				$this->applySearch($query);
				//counting on a subquery works also with distinct, group by and having
				try {
					$statement = \DB::getPdo()->prepare("SELECT COUNT(*) AS total FROM (" . $query->toSql() . ") AS montitable_total");
					$statement->execute($query->getBindings());
					$count = (int)$statement->fetchColumn();
				}
				catch(\Throwable $exception) {
					$count = $query->get()->count();
				}
			}
			$this->total = $count;
			$this->filtered = $count;
			return $count;
		}

		/**
		 * Reads the rows of the requested page and turns every model into the cells of a row.
		 *
		 * The cells are printed as HTML: escape the values written by the users with e().
		 *
		 * @param \Closure $closure Receives a model and returns the list of its cells.
		 *
		 * @return void
		 */
		public function parseRows(\Closure $closure) {
			$this->parsed_rows = $this->getRows()->map($closure)->toArray();
		}

		/**
		 * Sets the rows directly, instead of parsing the models.
		 *
		 * @param array $parsed_rows One list of cells for each row, printed as HTML.
		 *
		 * @return array The rows just set.
		 */
		public function setParsedRows(array $parsed_rows) {
			return $this->parsed_rows = $parsed_rows;
		}

		/**
		 * Returns the rows set by parseRows() or setParsedRows().
		 *
		 * @return array
		 */
		public function getParsedRows() : array {
			return $this->parsed_rows;
		}

		/**
		 * Builds the answer of the table: return it from the controller.
		 *
		 * Without parsed rows the cells are the values of the columns of setColumnsOrder(), printed as HTML.
		 * "recordsTotal" and "recordsFiltered" both count the rows that match the search.
		 *
		 * @return array With the keys "recordsTotal", "recordsFiltered" and "data".
		 */
		public function getResponseArray() : array {
			$data = $this->parsed_rows;
			if(empty($data)) {
				$data = $this->getRows()->map(function($model) {
					$attributes = $model->toArray();
					$row = [];
					foreach(array_filter($this->columns) as $column) {
						$row[] = $attributes[$column] ?? "";
					}
					return $row;
				})->toArray();
			}
			$this->countRows();
			return [
				"recordsTotal" => $this->total,
				"recordsFiltered" => $this->filtered,
				"data" => $data
			];
		}

		/**
		 * The valid ordering of the request, or the default one.
		 *
		 * @return array Column as key and direction as value.
		 */
		private function getOrder() : array {
			$order = [];
			$requested_order = $this->request->input("ordering", []);
			foreach(is_array($requested_order) ? $requested_order : [] as $index => $direction) {
				if(!empty($this->columns[$index]) && is_string($direction) && in_array(strtolower($direction), ["asc", "desc"])) {
					$order[$this->columns[$index]] = $direction;
				}
			}
			return $order ?: $this->default_order;
		}

		/**
		 * Adds to the query the search of the request, grouped to keep the other conditions.
		 *
		 * @param \Illuminate\Database\Eloquent\Builder $query The query to filter.
		 *
		 * @return void
		 */
		private function applySearch(\Illuminate\Database\Eloquent\Builder $query) {
			$term = $this->request->input("q", "");
			if(!is_string($term) || $term === "") {
				return;
			}
			$query->where(function($search_query) use ($term) {
				foreach($this->columns as $column) {
					if(empty($column) || in_array($column, $this->ignore_search_columns)) {
						continue;
					}
					if($this->search_type === "strict") {
						$this->addWholeWordSearch($search_query, $column, $term);
					}
					else {
						//case insensitive on every database
						$search_query->orWhereLike($column, "%" . $term . "%");
					}
				}
				foreach($this->custom_searches as $closure) {
					$closure($search_query, $term);
				}
			});
		}

		/**
		 * Adds to the search the rows where the column has the text as a whole word.
		 * Every database writes regular expressions in its own way.
		 *
		 * @param \Illuminate\Database\Eloquent\Builder $search_query The group of the search.
		 * @param string                                $column       The column to search in.
		 * @param string                                $term         The searched text.
		 *
		 * @return void
		 */
		private function addWholeWordSearch(\Illuminate\Database\Eloquent\Builder $search_query, string $column, string $term) {
			$connection = $search_query->getQuery()->getConnection();
			$quoted_term = preg_quote($term);

			if($connection->getDriverName() === "pgsql") {
				//the cast allows the search on columns that are not text
				$wrapped_column = $connection->getQueryGrammar()->wrap($column);
				$search_query->orWhereRaw($wrapped_column . "::text ~* ?", ["\\y" . $quoted_term . "\\y"]);
				return;
			}
			if($connection->getDriverName() === "sqlite") {
				//SQLite has the REGEXP operator but not the function behind it
				$connection->getPdo()->sqliteCreateFunction("regexp", function($pattern, $value) {
					return preg_match("#" . $pattern . "#iu", (string)$value);
				}, 2);
			}
			$search_query->orWhere($column, "REGEXP", "\\b" . $quoted_term . "\\b");
		}
	}