<?php
	namespace App\Classes;

	/**
	 * Answers the requests of the MontiTable.js tables: search, ordering and pagination of a query.
	 */
	class MontiTable {

		private \Illuminate\Database\Eloquent\Builder $query;
		private array $columns = [];
		private array $default_order = [];
		private array $custom_searches = [];
		private array $ignore_search_columns = [];
		private array $parsed_rows = [];
		private ?int $count_value = null;
		private string $search_type = "substring";

		public int $total = 0;
		public int $filtered = 0;

		public function __construct(
			\Illuminate\Database\Eloquent\Builder $query,
			private readonly \App\System\Http\ServerRequest $request
		) {
			$this->query = $query;
		}

		/**
		 * @param      array  $columns  The column of every cell of the table, an empty string if it has none.
		 *                              They are used both for ordering and searching
		 */
		public function setColumnsOrder(array $columns) {
			$this->columns = $columns;
		}

		/**
		 * @param      array|\Illuminate\Support\Collection  $default_order  Column => direction, or a collection of
		 *                                                                   objects with name and direction.
		 *                                                                   Used when the table is not ordered
		 */
		public function setDefaultOrder(array|\Illuminate\Support\Collection $default_order) {
			if($default_order instanceof \Illuminate\Support\Collection) {
				$default_order = $default_order->pluck("direction", "name")->all();
			}
			//columns without a direction are not ordered
			$this->default_order = array_filter($default_order);
		}

		public function ignoreSearchOn(array $columns) {
			$this->ignore_search_columns = $columns;
		}

		/**
		 * @param      \Closure  $closure  Receives the query and the searched term, to add other "or" clauses
		 */
		public function addSearchClause(\Closure $closure) {
			$this->custom_searches[] = $closure;
		}

		/**
		 * @param      string  $search_type  "substring" or "strict" (whole words only)
		 */
		public function searchType(string $search_type) {
			if(in_array($search_type, ["substring", "strict"])) {
				$this->search_type = $search_type;
			}
		}

		public function model() {
			return $this->query;
		}

		public function updateModel(\Illuminate\Database\Eloquent\Builder $query) {
			$this->query = $query;
		}

		/**
		 * The query with the ordering and the search of the request, without pagination.
		 *
		 * @return     \Illuminate\Database\Eloquent\Builder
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
		 * @param      \Closure  $closure  Receives the searched query and returns the rows count
		 */
		public function setCount(\Closure $closure) {
			$query = clone $this->query;
			$this->applySearch($query);
			$this->count_value = $closure($query);
		}

		public function setCountRaw(int $count) {
			$this->count_value = $count;
		}

		/**
		 * The models of the requested page, all of them without a "length" in the request.
		 *
		 * @return     \Illuminate\Database\Eloquent\Collection
		 */
		public function getRows() {
			$query = $this->build();
			$length = (int)$this->request->input("length");
			if($length > 0) {
				$query->skip(max(0, (int)$this->request->input("offset")))->take($length);
			}
			return $query->get();
		}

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
		 * @param      \Closure  $closure  Turns a model into the list of the cells, printed as HTML
		 */
		public function parseRows(\Closure $closure) {
			$this->parsed_rows = $this->getRows()->map($closure)->toArray();
		}

		public function setParsedRows(array $parsed_rows) {
			return $this->parsed_rows = $parsed_rows;
		}

		public function getParsedRows() : array {
			return $this->parsed_rows;
		}

		/**
		 * Without parsed rows the cells are the values of the ordering columns.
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
						$search_query->orWhere($column, "REGEXP", "\\b" . preg_quote($term) . "\\b");
					}
					else {
						$search_query->orWhere($column, "LIKE", "%" . $term . "%");
					}
				}
				foreach($this->custom_searches as $closure) {
					$closure($search_query, $term);
				}
			});
		}
	}
