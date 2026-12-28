<?php
 
namespace App\System\Observers;
 
class ModelsObserver {

    public function retrieved($model): void {}

    /**
     * Sets "creation_user" to the logged user, 0 if nobody or if there is no "Auth" class.
     * @param      \App\System\MVC\Model  $model  Model
     */
    public function creating($model): void {
        if(\DB::connection($model->getConnection()->getName())->getSchemaBuilder()->hasColumn($model->getTable(), 'creation_user')) {
            $model->creation_user = class_exists("Auth") ? (\Auth::id() ?? 0) : 0;
        }
    }

    public function created($model): void {}

    public function updating($model): void {}

    public function updated($model): void {}

    public function saving($model): void {}

    public function saved($model): void {}

    /**
     * Fills the deletion fields of soft deletable models.
     * @param      \App\System\MVC\Model  $model  Model
     */
    public function deleting($model): void {
        $uses = class_uses_recursive($model);
        if(in_array("Illuminate\Database\Eloquent\SoftDeletes", $uses)) {
            $model->_delete(null, $model->getConnection()->getName());
        }
    }

    public function deleted($model): void {}

    public function trashed($model): void {}

    public function forceDeleting($model): void {}

    public function forceDeleted($model): void {}

    public function restoring($model): void {}

    public function restored($model): void {}

    public function replicating($model): void {}
}