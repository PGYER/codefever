<?php

require_once APPPATH . '/libraries/storage.php';
require_once APPPATH . '/controllers/base.php';

use service\Utility\Avatar;

class File extends Base
{
    public function __construct()
    {
        parent::__construct();
    }

    public function fetch()
    {
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        $key = $this->uri->segment(4);
        if ($this->uri->segment(3) !== 'avatar' || !is_string($key) || !preg_match('/\A[a-f0-9]{32}\z/i', $key)) {
            http_response_code(404);
            return;
        }
        $storage = Storage::factory('avatar');
        $path = $storage->getAbsolutePath($storage->getPathByFileName($key));
        $image = Avatar::png($path);
        if ($image === FALSE) {
            http_response_code(404);
            return;
        }

        header('Content-Type: image/png');
        echo $image;
    }
}
