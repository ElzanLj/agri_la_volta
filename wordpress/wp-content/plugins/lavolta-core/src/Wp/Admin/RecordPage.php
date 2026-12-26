<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin;

use Closure;
use LaVolta\Admin\ErrorMessages;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\ConflictException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Repository\AdminQueryRepository;
use LaVolta\Wp\Plugin;

/**
 * A page with a list of records and the screens of one of them. What to show (and with which status code) is
 * decided in load-{hook}, before any output; render() only prints it.
 */
abstract class RecordPage extends Page
{
    /** @var ?array{0: string, 1: string, 2: array<string, mixed>} template, title, data */
    private ?array $screen = null;

    /** Chooses the screen of a request that handlePost() has not already answered. */
    abstract protected function prepare(): void;

    public function load(): void
    {
        parent::load();
        if ($this->screen === null) {
            $this->prepare();
        }
    }

    public function render(): void
    {
        if ($this->screen !== null) {
            View::render(...$this->screen);
        }
    }

    /** @param array<string, mixed> $data */
    protected function show(string $template, string $title, array $data = [], int $status = 200): void
    {
        if ($status !== 200) {
            status_header($status);
        }
        $this->screen = [$template, $title, $data];
    }

    /** Inside the frame of WordPress, with the menu. */
    protected function notFound(): void
    {
        $this->show('not_found', __('Pagina non trovata', 'lavolta'), ['list' => $this->slug()], 404);
    }

    protected function hasId(): bool
    {
        return isset(Input::queryAll()['id']);
    }

    /** The id of the address: a positive integer, otherwise null. */
    protected function id(): ?int
    {
        $value = Input::query('id');
        return preg_match('/^[1-9]\d{0,9}\z/', $value) === 1 ? (int) $value : null;
    }

    protected function queries(): AdminQueryRepository
    {
        return new AdminQueryRepository(Plugin::app()->db());
    }

    /** @return array{page: int, pages: int, total: int} */
    protected function pagination(int $page, int $total, int $perPage): array
    {
        return ['page' => $page, 'pages' => max(1, (int) ceil($total / $perPage)), 'total' => $total];
    }

    protected static function busyMessage(): string
    {
        return __('Il sistema è occupato: riprova tra qualche istante.', 'lavolta');
    }

    /**
     * An action without fields to write again: its business errors become a message and a redirect.
     *
     * @param Closure(): mixed $action
     * @param Closure(mixed): string $successMessage
     * @param Closure(mixed): string $successUrl
     */
    protected function attempt(Closure $action, Closure $successMessage, Closure $successUrl, string $failureUrl): never
    {
        try {
            $result = $action();
        } catch (ConflictException $e) {
            Flash::error(ErrorMessages::conflict($e));
            $this->redirect($failureUrl);
        } catch (StateException $e) {
            Flash::error(ErrorMessages::forCode($e->reason));
            $this->redirect($failureUrl);
        } catch (ValidationException $e) {
            Flash::error(implode(' ', ErrorMessages::forFields($e->errors())));
            $this->redirect($failureUrl);
        } catch (BusyException) {
            Flash::error(self::busyMessage());
            $this->redirect($failureUrl);
        }

        Flash::ok($successMessage($result));
        $this->redirect($successUrl($result));
    }
}
