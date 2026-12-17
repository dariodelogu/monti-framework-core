<?php
	namespace App\System\MVC;

	class Model extends \Illuminate\Database\Eloquent\Model {

		protected $casts = [
					"id" => "integer",
					"deleted_at" => "datetime",
					"deletion_user" => "integer"
				],
				$connection = "default"
		;
	
		protected static function boot() {
			parent::boot();
			static::observe(\App\System\Observers\ModelsObserver::class);
		}

		/**
		 * Also fills "deletion_user": Laravel SoftDeletes sets "deleted_at" only.
		 * @param      string|null  $date  Deletion date in "Y-m-d H:i:s" format, now if null
		 * @param      string  $connection  Connection used to inspect the table columns
		 * @return     bool
		 */
		public function _delete(?string $date = null, string $connection = "default") {
			if(\DB::connection($connection)->getSchemaBuilder()->hasColumn($this->getTable(), 'deleted_at')) {
				$this->deleted_at = $date ?? date("Y-m-d H:i:s");
			}
			if(\DB::connection($connection)->getSchemaBuilder()->hasColumn($this->getTable(), 'deletion_user')) {
				$this->deletion_user = class_exists("Auth") ? (\Auth::id() ?? 0) : 0;
			}
			return $this->save();
		}

		/**
		 * 404 if not found.
		 * @param      int|string  $id  Model id
		 * @return     static
		 */
		public static function findOr404(int|string $id) {
			$find = static::find($id);
			abort_if(!$find, 404);
			return $find;
		}

		/**
		 * @return     \Illuminate\Database\Eloquent\Relations\BelongsTo
		 */
		public function user() {
			return $this->belongsTo(\App\Modules\Users\User::class, "user_id");
		}

		/**
		 * Deleted users included.
		 * @return     \Illuminate\Database\Eloquent\Relations\BelongsTo
		 */
		public function creationUser() {
			return $this->belongsTo(\App\Modules\Users\User::class, "creation_user")->withTrashed();
		}
	}