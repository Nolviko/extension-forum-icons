<?php

declare(strict_types=1);

namespace NolvikoExt\ForumIcons;

use Doctrine\DBAL\Connection;
use Nolviko\Core\Http\ErrorResponder;
use Nolviko\Core\Http\InstallerPage;
use Nolviko\Core\Http\RouteHandler;
use Nolviko\Core\Locale\MessageTranslator;
use Nolviko\Core\Routing\CoreRoutes;
use Nolviko\Core\Routing\Router;
use Nolviko\Core\Session\CsrfTokens;
use Nolviko\Core\Session\Session;
use Nolviko\Core\View\SafeHtml;
use Nolviko\Core\View\TemplateRenderer;
use Nolviko\Modules\Admin\Http\AdminNavigation;
use Nolviko\Modules\Admin\Http\AdminSession;
use Nolviko\Modules\Admin\Infrastructure\DbalAdminAudit;
use Nolviko\Modules\Content\Domain\ContentRejected;
use Nolviko\Modules\Content\Infrastructure\SiteImages;
use Nolviko\Modules\Users\Http\RequestSubject;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * `/ext/nolviko/forum-icons/admin` (2026-12-02): every forum with its image, an upload field and a remove button.
 * Administrators only, with a password confirmation from the last 15 minutes; every change is audited.
 */
final class AdminHandler implements RouteHandler
{
    public const ROUTE = 'nolviko.forum_icons.admin';

    public const MAX_SIDE = 250;

    private const FLASH = '_nolviko_forum_icons_notice';

    public function __construct(
        private readonly MessageTranslator $translator,
        private readonly TemplateRenderer $views,
        private readonly RequestSubject $subjects,
        private readonly AdminSession $admin,
        private readonly CsrfTokens $csrf,
        private readonly Router $router,
        private readonly Session $session,
        private readonly Connection $db,
        private readonly SiteImages $images,
        private readonly DbalAdminAudit $audit,
        private readonly ErrorResponder $errors,
        private readonly IconStore $store,
    ) {
    }

    public function handle(Request $request, array $parameters): Response
    {
        $subject = $this->subjects->of($request);
        if ($subject->userId === null || !$subject->allows('admin.access')) {
            return $subject->userId === null
                ? InstallerPage::redirect($this->router->generate(CoreRoutes::LOGIN)) : $this->errors->denied();
        }

        $forums = $this->db->fetchAllAssociative(
            "SELECT id, title FROM forums WHERE type <> 'category' ORDER BY sort_order, id LIMIT 500",
        );
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->admin->isFresh()) {
                $error = $this->text('reauth');
            } else {
                try {
                    $this->save($request, array_map(intval(...), array_column($forums, 'id')));
                    $this->audit->record((int) $subject->userId, 'nolviko.forum_icons.saved');
                    $this->session->set(self::FLASH, $this->text('saved'));

                    return InstallerPage::redirect($this->router->generate(self::ROUTE));
                } catch (ContentRejected) {
                    $error = $this->text('error_image');
                } catch (Throwable) {
                    $error = $this->text('error_failed');
                }
            }
        }

        $notice = $this->session->get(self::FLASH);
        $this->session->remove(self::FLASH);
        $body = (is_string($notice) ? '<p role="status">' . $this->e($notice) . '</p>' : '')
            . ($error === null ? '' : '<p role="alert">' . $this->e($error) . '</p>')
            . ($this->admin->isFresh() ? '' : '<p>' . $this->e($this->text('reauth')) . ' <a href="'
                . $this->e($this->router->generate(CoreRoutes::ADMIN_REAUTH)) . '">'
                . $this->e($this->translator->translate('admin.reauth.title')) . '</a></p>')
            . $this->rows($forums);
        $html = $this->views->render('extensions/admin_page.twig', [
            'title' => $this->text('title'),
            'nav' => AdminNavigation::items($this->router, $this->translator, CoreRoutes::ADMIN_EXTENSIONS),
            'body' => new SafeHtml($body),
        ]);

        return new Response($html, $error === null ? 200 : 422, [
            'Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store, private',
        ]);
    }

    /** @param list<int> $forums */
    private function save(Request $request, array $forums): void
    {
        $forum = (int) $request->request->get('forum', '0');
        if (!in_array($forum, $forums, true)) {
            throw new ContentRejected('content_image_invalid');
        }
        if ($request->request->get('remove') === '1') {
            $old = $this->store->set($forum, null);
        } else {
            $file = $request->files->get('icon');
            if (!$file instanceof UploadedFile || !$file->isValid() || $file->getSize() > SiteImages::MAX_BYTES) {
                throw new ContentRejected('content_image_invalid');
            }
            $bytes = (string) file_get_contents($file->getPathname(), false, null, 0, SiteImages::MAX_BYTES + 1);
            $image = $this->images->store($bytes, SiteImages::MAX_BYTES, self::MAX_SIDE, self::MAX_SIDE);
            try {
                $old = $this->store->set($forum, $image['key'] . '.' . SiteImages::TYPES[$image['mime']]);
            } catch (Throwable $failure) {
                $this->images->remove($image['key']);
                throw $failure;
            }
        }
        if ($old !== null) {
            $this->images->remove($old);
        }
    }

    /** @param list<array<string, mixed>> $forums */
    private function rows(array $forums): string
    {
        $icons = $this->store->all();
        $disabled = $this->admin->isFresh() ? '' : ' disabled';
        $html = '<p class="meta">' . $this->e($this->text('help')) . '</p>';
        foreach ($forums as $forum) {
            $id = (int) $forum['id'];
            $icon = $icons[$id] ?? null;
            $html .= '<form method="post" enctype="multipart/form-data" class="card" action="'
                . $this->e($this->router->generate(self::ROUTE)) . '"><input type="hidden" name="'
                . $this->e(CsrfTokens::FIELD) . '" value="' . $this->e($this->csrf->token())
                . '"><input type="hidden" name="forum" value="' . $id . '"><p>'
                . ($icon === null ? '' : '<img class="ftile-image" width="56" height="56" alt="" src="'
                    . $this->e(self::url($this->router, $icon)) . '"> ')
                . '<strong dir="auto">' . $this->e((string) $forum['title']) . '</strong></p><p><input type="file"'
                . ' name="icon" accept="image/png,image/jpeg,image/gif,image/webp" aria-label="'
                . $this->e($this->text('image') . ': ' . $forum['title']) . '"></p><p><button type="submit"' . $disabled
                . '>' . $this->e($this->text('upload')) . '</button>'
                . ($icon === null ? '' : ' <button type="submit" class="btn-s" name="remove" value="1"' . $disabled
                    . '>' . $this->e($this->text('remove')) . '</button>')
                . '</p></form>';
        }

        return $html;
    }

    public static function url(Router $router, string $name): string
    {
        [$key, $extension] = explode('.', $name);

        return $router->generate(CoreRoutes::SITE_IMAGE, ['key' => $key, 'ext' => $extension]);
    }

    private function text(string $key): string
    {
        return $this->translator->translate('nolviko.forum_icons.' . $key);
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
