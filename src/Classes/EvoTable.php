<?php
	namespace App\Classes;

    /**
     * A class to handle and automatize EvoTable.js requests.
     */
    class EvoTable {

        private $model,
                $request,
                $columns = [],
                $default_order = [],
                $search_term = "",
                $custom_searches = [],
                $parsed_rows = [],
                $ignore_search_columns = [],
                $count_val = null,
                $search_type = "substring"
        ;

        public $total = 0,
               $filtered = 0
        ;

        /**
         * Constructs a new instance.
         *
         * @param      \Illuminate\Database\Eloquent\Builder  $model  The model class
         * @param      \App\System\Http\ServerRequest         $request      The request
         */
        public function __construct(\Illuminate\Database\Eloquent\Builder $model, \App\System\Http\ServerRequest $request) {
            $this->model = $model;
            $this->request = $request;
            $this->search_term = $request->input("q", "");
        }

        /**
         * Sets the columns order.
         *
         * @param      array  $columns  The columns
         */
        public function setColumnsOrder(array $columns) {
            $this->columns = $columns;
        }

        /**
         * Sets the default query order.
         *
         * @param      array  $columns   The columns
         */
        public function setDefaultOrder(array|\Illuminate\Support\Collection $cols) {
            $result = [];
            if(is_array($cols)) {
                foreach($cols as $name => $direction) {
                    $std = new \stdClass();
                    $std->name = $name;
                    $std->direction = $direction;
                    $result[] = $std;
                }
            }
            else {
                $result = $cols;
            }
            $this->default_order = $result;
        }

        /**
         * Sets the query ordering.
         *
         * @param      \Illuminate\Database\Eloquent\Builder  $model  The model
         */
        private function setOrdering(\Illuminate\Database\Eloquent\Builder $model) {
            $cols = [];
            foreach($this->request->input("ordering", []) as $i => $dir) {
                if(!empty($this->columns[$i])) {
                    $std = new \stdClass();
                    $std->name = $this->columns[$i];
                    $std->direction = $dir;
                    $cols[] = $std;
                }   
            }
            if(empty($cols) && !empty($this->default_order)) {
                $cols = $this->default_order;
            }

            foreach($cols as $col) {
                if(!empty($col->direction)) {
                    $model->orderBy($col->name, $col->direction);
                }
            }
        }

        /**
         * Ignore searching on given columns
         *
         * @param      array  $columns   The columns
         */
        public function ignoreSearchOn(array $columns) {
            $this->ignore_search_columns = $columns;
        }

        /**
         * Sets the query where clauses for searching.
         *
         * @param      \Illuminate\Database\Eloquent\Builder  $model  The model
         *
         * @return     \Illuminate\Database\Eloquent\Builder  Updated query
         */
        private function setSearch(\Illuminate\Database\Eloquent\Builder $model) {
            if(empty($this->search_term)) {
                return $model;
            }
            $model->where(function($query) {
                foreach($this->columns as $index => $column_name) {
                    if(!empty($column_name) && !in_array($column_name, $this->ignore_search_columns)) {
                        if($this->search_type === "substring") {
                            $query->orWhere($column_name, "LIKE", "%" . $this->search_term . "%");
                        }
                        else if($this->search_type === "strict") {
                            $query->orWhere($column_name, "REGEXP", "\\b" . $this->search_term . "\\b");
                        }
                    }
                }
                foreach($this->custom_searches as $closure) {
                    $closure($query, $this->search_term);
                }
            });
            return $model;
        }

        /**
         * Adds a extra search clause.
         *
         * @param      \closure  $closure  The closure
         */
        public function addSearchClause(\closure $closure) {
            $this->custom_searches[] = $closure;
        }

        /**
         * Sets the rows search type.
         * 
         * "strict" for exact match.
         * "substring" allows substrings.
         *
         * @param string $value
         * @return void
         */
        public function searchType(string $value) {
            if(in_array($value, ["substring", "strict"])) {
                $this->search_type = $value;
            }
        }

        /**
         * Return \Illuminate\Database\Eloquent\Builder $model
         *
         * @return     \Illuminate\Database\Eloquent\Builder
         */
        public function model() {
            return $this->model;
        }

        /**
         * Update \Illuminate\Database\Eloquent\Builder $model
         *
         * @param      \Illuminate\Database\Eloquent\Builder  $model  The model
         */
        public function updateModel(\Illuminate\Database\Eloquent\Builder $model) {
            $this->model = $model;
        }

        /**
         * Build the query
         *
         * @return     \Illuminate\Database\Eloquent\Builder
         */
        public function build() {
            $model = clone $this->model;
            $this->setOrdering($model);
            $this->setSearch($model);
            return $model;
        }

        /**
         * Sets a custom rows count logic.
         *
         * @param \Closure $closure
         * @return void
         */
        public function setCount(\Closure $closure) {
            $model = clone $this->model;
            $this->setSearch($model);
            $this->count_val = $closure($model);
        }

        /**
         * Sets a raw rous count total.
         *
         * @param integer $count
         * @return void
         */
        public function setCountRaw(int $count) {
            $this->count_val = $count;
        }

        /**
         * Gets the query resulting rows.
         *
         * @return     Illuminate\Database\Eloquent\Collection  Collection of models.
         */
         public function getRows() {
            $model = $this->build();
            $length = (int)$this->request->input("length");
            if($length > 0) {
                $model->skip($this->request->input("offset"))->take($length);
            }
            return $model->get();
        }

        /**
         * Returns rows count.
         *
         * @return void
         */
        public function countRows() {
            $model = clone $this->model;
            $this->setSearch($model);
            $count = $this->count_val;
            if(is_null($count)) {
                try {
                    $stat = \DB::getPdo()->prepare('SELECT COUNT(*) as total FROM (' . $model->toSql() . ') AS dt_total');
                    $stat->execute($model->getBindings());
                    $count = $stat->fetchAll(\PDO::FETCH_ASSOC)[0]["total"];
                }
                catch(\Throwable $t) {
                    $count = (clone $model)->get()->count();
                }
            }
            $this->total = $count;
            $this->filtered = $count;
            return $count;
        }

        /**
         * Apply a closure for each row.
         *
         * @param      \closure  $closure  The closure
         */
        public function parseRows(\closure $closure) {
            $this->parsed_rows = $this->getRows()->map(function($row) use ($closure) {
                return $closure($row);
            })->toArray();
        }

        /**
         * Sets parsed rows.
         *
         * @param array $data Rows
         *
         * @return void
         */
        public function setParsedRows(array $data) {
            return $this->parsed_rows = $data;
        }

        /**
         * Returns paresd rows.
         *
         * @return void
         */
        public function getParsedRows() {
            return $this->parsed_rows;
        }

        /**
         * Gets the response array for EvoTable.js.
         *
         * @return     array  The response array.
         */
        public function getResponseArray() {
            $data = $this->parsed_rows;
            if(empty($data)) {
                $data = $this->getRows()->map(function($item) {
                    $data = $item->toArray();
                    $row = [];
                    foreach($this->columns as $index => $column_name) {
                        if(!empty($column_name)) {
                            $row[] = $data[$column_name];
                        }
                    }
                    return $row;
                })->toArray();
            }
            $this->countRows();
            $result = [
                "recordsTotal" => $this->total,
                "recordsFiltered" => $this->filtered,
                "data" => $data
            ];
            return $result;
        }
    }
