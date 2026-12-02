<?php

declare(strict_types=1);

/*
 * Nolviko Forum icons extension (2026-12-02): an image for each forum on the board index instead of the letter
 * tile, uploaded in the admin panel (extension API 1.5.0).
 */

use Doctrine\DBAL\Connection;
use Nolviko\Core\Extensions\ExtensionContext;
use Nolviko\Core\Extensions\ExtensionProvider;
use Nolviko\Core\Http\ErrorResponder;
use Nolviko\Core\Locale\MessageTranslator;
use Nolviko\Core\Routing\RouteDefinition;
use Nolviko\Core\Routing\Router;
use Nolviko\Core\Session\CsrfTokens;
use Nolviko\Core\Session\Session;
use Nolviko\Core\View\TemplateRenderer;
use Nolviko\Modules\Admin\Http\AdminSession;
use Nolviko\Modules\Admin\Infrastructure\DbalAdminAudit;
use Nolviko\Modules\Content\Infrastructure\SiteImages;
use Nolviko\Modules\Permissions\Domain\PermissionDefinition;
use Nolviko\Modules\Permissions\Domain\PermissionType;
use Nolviko\Modules\Users\Http\RequestSubject;
use NolvikoExt\ForumIcons\AdminHandler;
use NolvikoExt\ForumIcons\IconStore;

require_once __DIR__ . '/IconStore.php';
require_once __DIR__ . '/AdminHandler.php';

return new class implements ExtensionProvider {
    public function register(ExtensionContext $context): void
    {
        $directory = $context->storage();
        $context->service(
            'nolviko.forum_icons.urls',
            static fn(Router $router): Closure => static fn(): array => array_map(
                static fn(string $name): string => AdminHandler::url($router, $name),
                (new IconStore($directory))->all(),
            ),
            [Router::class],
        );
        $urls = $context->lazy('nolviko.forum_icons.urls');
        $context->forumIcons(static fn(): array => $urls()());

        $context->permission(
            new PermissionDefinition('nolviko.forum_icons.manage', PermissionType::Bool, default: true),
        );
        $context->route(
            new RouteDefinition(
                AdminHandler::ROUTE,
                '/ext/nolviko/forum-icons/admin',
                ['GET', 'POST'],
                requiresHttps: true,
            ),
            'nolviko.forum_icons.manage',
            static fn(
                MessageTranslator $translator,
                TemplateRenderer $views,
                RequestSubject $subjects,
                AdminSession $admin,
                CsrfTokens $csrf,
                Router $router,
                Session $session,
                Connection $db,
                SiteImages $images,
                ErrorResponder $errors,
            ): AdminHandler => new AdminHandler(
                $translator,
                $views,
                $subjects,
                $admin,
                $csrf,
                $router,
                $session,
                $db,
                $images,
                new DbalAdminAudit($db),
                $errors,
                new IconStore($directory),
            ),
            [
                MessageTranslator::class, TemplateRenderer::class, RequestSubject::class, AdminSession::class,
                CsrfTokens::class, Router::class, Session::class, Connection::class, SiteImages::class,
                ErrorResponder::class,
            ],
        );
        $context->adminPage(AdminHandler::ROUTE);
    }
};
