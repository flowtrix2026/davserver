<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use Sabre\VObject;

/** Aufgabenseiten der Oberflaeche. */
trait TaskPages
{
    private function tasks(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $showDone = $this->query('done') === '1';
        $all = $library->tasks($this->zone);
        $lists = $library->calendarsFor('VTODO');
        $this->render('tasks', [
            'title' => 'Aufgaben', 'showDone' => $showDone, 'lists' => $lists,
            'tasks' => array_filter($all, static fn ($t) => $showDone || !$t['done']),
            'today' => (new \DateTimeImmutable('now', $this->zone))->format('Y-m-d'),
        ]);
    }

    private function task(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $uri = $this->query('uri');
        if ($uri === '') {
            $this->taskPage(['title' => '', 'description' => '', 'due' => '', 'priority' => 0, 'done' => false, 'series' => false], null, '', '', $library);

            return;
        }
        $list = $library->calendar($this->query('cal'));
        $object = $library->object($list, $uri);
        $todo = $object ? VObject\Reader::read($object['data'])->VTODO : null;
        if (!$todo) {
            $this->render('message', ['title' => 'Nicht gefunden', 'text' => 'Diese Aufgabe gibt es nicht oder sie ist nicht freigegeben.'], 404);

            return;
        }
        $this->taskPage(TaskForm::read($todo, $this->zone), $list, $uri, $object['etag'], $library);
    }

    private function taskPage(array $form, ?array $list, string $uri, string $etag, Library $library, ?SaveError $error = null): void
    {
        $writable = array_values(array_filter($library->calendarsFor('VTODO'), static fn ($c) => $c['writable']));
        if ($uri === '' && !$writable) {
            $this->forbidden();

            return;
        }
        $this->render('task', [
            'title' => $uri === '' ? 'Neue Aufgabe' : $form['title'], 'form' => $form, 'list' => $list, 'uri' => $uri, 'etag' => $etag,
            'writable' => $writable, 'editable' => $uri === '' || ($list['writable'] ?? false), 'problem' => $error?->getMessage(),
        ], $error?->getCode() ?: 200);
    }

    private function saveTask(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $list = $library->calendar($this->field('cal'));
        $uri = $this->field('uri');
        $etag = $this->field('etag', false);
        $action = $this->field('action');
        $form = ['title' => $this->field('title'), 'description' => $this->field('description'), 'due' => $this->field('due'),
            'priority' => (int) $this->field('priority'), 'done' => false, 'series' => false];
        try {
            if (!$list || !$list['writable'] || !in_array('VTODO', $list['components'], true)) {
                throw new SaveError('Dafür fehlt dir das Schreibrecht.', 403);
            }
            $writer = new DavWriter($this->tenant, $this->pdo, $this->user['username']);
            $path = "calendars/{$this->user['username']}/{$list['key']}/";
            if ($uri === '') {
                $writer->put($path . bin2hex(random_bytes(16)) . '.ics', TaskForm::create($form, $this->zone), 'text/calendar', null);
            } else {
                $object = $library->object($list, $uri) ?? throw new SaveError('Der Eintrag ist nicht mehr vorhanden.', 404);
                if ($action === 'delete') {
                    $writer->delete($path . $uri, $etag);
                    $_SESSION['flash'] = 'Aufgabe gelöscht.';
                    $this->redirect('tasks');

                    return;
                }
                if ($object['etag'] !== $etag) {
                    throw new SaveError('Der Eintrag wurde inzwischen geändert. Nichts wurde überschrieben. Bitte neu öffnen.', 409);
                }
                $cal = VObject\Reader::read($object['data']);
                $data = in_array($action, ['done', 'reopen'], true) ? TaskForm::toggle($cal, $action === 'done') : TaskForm::update($cal, $form, $this->zone);
                $writer->put($path . $uri, $data, 'text/calendar', $etag);
            }
        } catch (SaveError $e) {
            $this->taskPage($form, $list, $uri, $etag, $library, $e);

            return;
        }
        $_SESSION['flash'] = 'Aufgabe gespeichert.';
        $this->redirect('tasks');
    }
}
