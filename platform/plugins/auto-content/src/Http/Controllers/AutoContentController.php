<?php

namespace FoxSolution\AutoContent\Http\Controllers;

use Botble\Base\Http\Controllers\BaseController;
use Botble\Base\Http\Responses\BaseHttpResponse;
use FoxSolution\AutoContent\Actions\Traits\AutoContentGenerate;
use FoxSolution\AutoContent\Actions\Traits\AutoContentSettings;
use Illuminate\Http\Request;

class AutoContentController extends BaseController
{
    use AutoContentGenerate;
    use AutoContentSettings;

    public function __construct(
        protected Request $request,
        protected BaseHttpResponse $response
    ) {}
}
