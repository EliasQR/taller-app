<?php
declare(strict_types=1); require_once dirname(__DIR__,2).'/app/bootstrap.php'; use TallerApp\Auth\Auth; use TallerApp\View\Layout; $user=Auth::requireAuthenticated(); Layout::start($title,$user,$active); ?><h1><?=e($title)?></h1><p class="muted">Este módulo está en desarrollo.</p><?php Layout::end();
