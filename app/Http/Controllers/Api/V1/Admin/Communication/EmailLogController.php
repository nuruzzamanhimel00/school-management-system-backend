<?php

namespace App\Http\Controllers\Api\V1\Admin\Communication;

use App\Http\Controllers\Controller;
use App\Http\Resources\Notices\EmailLogResource;
use App\Models\EmailLog;
use App\Services\Mail\EmailService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EmailLogController extends Controller
{
    public function __construct(private readonly EmailService $emails) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->input('filter', []);

        return EmailLogResource::collection($this->emails->paginate(
            is_array($filters) ? $filters : [],
            $request->string('search')->toString() ?: null,
            Pagination::perPage($request),
        ));
    }

    public function retry(int $id): EmailLogResource
    {
        return new EmailLogResource($this->emails->retry(EmailLog::query()->findOrFail($id)));
    }
}
