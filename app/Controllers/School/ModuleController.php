<?php
declare(strict_types=1);

namespace ExamCore\Controllers\School;

use ExamCore\Core\Exceptions\HttpException;
use ExamCore\Core\Request;
use ExamCore\Core\Response;
use ExamCore\Support\ModuleCatalog;

/** The page behind a sidebar module that is still being built: what it will do, so the school can see the whole platform. */
final class ModuleController extends SchoolController
{
    public function show(Request $request, array $parameters): Response
    {
        $module = ModuleCatalog::find((string) ($parameters['key'] ?? '')) ?? throw HttpException::notFound();
        if (($module['path'] ?? null) !== null) {
            return Response::redirect(url((string) $module['path']), 302); // it already exists: go there
        }
        return $this->page($request, 'school/modules/soon', $this->base((string) $module['label']) + ['module' => $module]);
    }
}
