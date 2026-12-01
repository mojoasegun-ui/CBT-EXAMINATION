<?php
declare(strict_types=1);

namespace ExamCore\Controllers\Console;

use ExamCore\Controllers\PortalController;
use ExamCore\Core\Request;
use ExamCore\Core\Response;

/**
 * Owner Console → Developer guide: how the software is built and released (handbook), and the updates log
 * (config/changelog.php) with every release, its commits, database update and main files.
 */
final class GuideController extends PortalController
{
    public function index(Request $request): Response
    {
        $tab = $request->query('tab') === 'updates' ? 'updates' : 'guide';
        $root = (string) $this->service('root');
        $log = is_file($root . '/config/changelog.php') ? require $root . '/config/changelog.php' : [];
        return $this->page($request, 'console/guide/index', [
            'area' => 'console',
            'title' => 'Developer guide',
            'tab' => $tab,
            'changelog' => is_array($log) ? $log : [],
        ]);
    }
}
