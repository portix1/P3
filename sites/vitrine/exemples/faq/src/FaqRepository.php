<?php
declare(strict_types=1);

namespace PortixModule\Faq;

final class FaqRepository
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /** @return list<array{id:int,question:string,answer:string,position:int}> */
    public function all(): array
    {
        return $this->pdo->query('SELECT id, question, answer, position FROM faq_items ORDER BY position, id')
            ->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function find(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT id, question, answer, position FROM faq_items WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $statement->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    public function save(int $id, string $question, string $answer, int $position): void
    {
        $values = ['question' => $question, 'answer' => $answer, 'position' => $position];
        if ($id > 0) {
            $this->pdo->prepare('UPDATE faq_items SET question = :question, answer = :answer, position = :position WHERE id = :id')
                ->execute($values + ['id' => $id]);
            return;
        }
        $this->pdo->prepare('INSERT INTO faq_items (question, answer, position) VALUES (:question, :answer, :position)')
            ->execute($values);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM faq_items WHERE id = :id')->execute(['id' => $id]);
    }
}
