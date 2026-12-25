<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Trash;

/** Papierkorb ansehen, wiederherstellen, endgueltig loeschen. */
trait TrashPages
{
    private function trash(): void
    {
        if ($this->user['role'] === 'guest') {
            $this->forbidden();

            return;
        }
        $this->render('trash', ['title' => 'Papierkorb', 'items' => (new Trash($this->pdo))->visible($this->user['username']), 'days' => Trash::DAYS, 'zone' => $this->zone]);
    }

    private function trashAction(): void
    {
        try {
            $bin = new Trash($this->pdo);
            if ($this->field('action') === 'discard') {
                $bin->discard($this->user['username'], $this->field('key'));
                $_SESSION['flash'] = 'Endgültig gelöscht.';
            } else {
                $_SESSION['flash'] = $bin->restore($this->user['username'], $this->field('key'));
            }
        } catch (\InvalidArgumentException $e) {
            $_SESSION['error'] = $e->getMessage();
        }
        $this->redirect('trash');
    }
}
