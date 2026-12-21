<?php
    namespace App\System\Http;

    /**
     * A file added to the request by code, not uploaded by the browser.
     */
    class AddedFile extends \Laminas\Diactoros\UploadedFile {

        /**
         * @var string The path of the source file
         */
        private $source_path;

        /**
         * @param string $path The file path.
         * @param string $name The file name.
         * @param string $mime_type The MIME type of the file.
         */
        public function __construct(string $path, string $name, string $mime_type) {
            //a stream, because moveTo() of a path works only for the files uploaded with the request
            parent::__construct(
                new \Laminas\Diactoros\Stream($path, "r"),
                filesize($path),
                UPLOAD_ERR_OK,
                $name,
                $mime_type
            );
            $this->source_path = $path;
        }

        /**
         * Move the file to the target path.
         *
         * @param string $targetPath Path to which to move the file.
         */
        public function moveTo(string $targetPath): void {
            //writing on the source itself would empty it
            if(file_exists($targetPath) && realpath($targetPath) === realpath($this->source_path)) {
                return;
            }
            parent::moveTo($targetPath);
            unlink($this->source_path);
        }
    }
