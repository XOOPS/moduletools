<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Common;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\Module\Helper;
use Xmf\Permissions\GroupPermissionSynchronizer as Outcome;
use Xoops\ModuleTools\Common\Blocksadmin;

/**
 * The message after a block permission save names what happened to the blocks of the request:
 * nothing to report, a failure that kept the previous grants, a failure next to blocks whose new
 * grants were saved, or a failed restore.
 */
#[CoversClass(Blocksadmin::class)]
final class BlocksadminPermissionMessageTest extends TestCase
{
    public static function outcomes(): iterable
    {
        yield 'failure alone' => [[Outcome::UNCHANGED, Outcome::RESTORED], 'the previous permissions were kept'];
        yield 'failure next to a saved block' => [[Outcome::REPLACED, Outcome::LOCK_TIMEOUT, Outcome::UNCHANGED], 'Some block permissions were saved'];
        yield 'saved block after the failure' => [[Outcome::READ_FAILED, Outcome::REPLACED], 'Some block permissions were saved'];
        yield 'failed restore' => [[Outcome::REPLACED, Outcome::RESTORE_FAILED], 'could not be restored'];
    }

    /** @param list<string> $outcomes */
    #[Test]
    #[DataProvider('outcomes')]
    public function aFailedSaveStopsWithTheMessageForItsOutcomes(array $outcomes, string $expected): void
    {
        try {
            $this->check($outcomes);
            self::fail('A failed save must stop with a message.');
        } catch (\RuntimeException $stop) {
            self::assertStringContainsString($expected, $stop->getMessage());
        }
    }

    #[Test]
    public function savedAndUnchangedBlocksPassWithoutAMessage(): void
    {
        $this->check([Outcome::REPLACED, Outcome::UNCHANGED]);
        $this->addToAssertionCount(1);
    }

    /** A deleted block whose read grants could not be removed is not reported as a clean delete. */
    #[Test]
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function aBlockWhoseGrantsStayIsReported(): void
    {
        require_once \dirname(__DIR__) . '/fixtures/block-delete.php';
        $GLOBALS['xoopsSecurity'] = new class {
            public function check(): bool
            {
                return true;
            }
        };
        $admin = (new \ReflectionClass(Blocksadmin::class))->newInstanceWithoutConstructor();
        $admin->db = new class {
            public function prefix(string $table): string
            {
                return 'x_' . $table;
            }

            public function exec(string $sql): bool
            {
                return true;
            }
        };
        $helper = $this->createStub(Helper::class);
        $helper->method('redirect')->willReturnCallback(static function (string $url, int $time, string $message): never {
            throw new \RuntimeException($message);
        });
        $admin->helper = $helper;

        // null: the handler throws, after the block itself is gone.
        $cases = [[false, 'its permissions could not be removed'], [null, 'its permissions could not be removed'], [true, 'Database updated']];
        foreach ($cases as [$deleted, $message]) {
            $GLOBALS['blockDeleteHandler'] = new class ($deleted) {
                public function __construct(private readonly ?bool $deleted)
                {
                }

                public function deleteByModule(int $moduleId, string $name, int $itemId): bool
                {
                    if ($this->deleted === null) {
                        throw new \LogicException('The permission table is not available.');
                    }
                    return $this->deleted && $moduleId === 1 && $name === 'block_read' && $itemId === 7;
                }

                public function getGroupIds(): array
                {
                    return [];
                }

                public function getItemIds(): array
                {
                    return [];
                }

                public function checkRight(): bool
                {
                    return false;
                }

                public function addRight(): bool
                {
                    return false;
                }
            };
            try {
                $admin->deleteBlock(7);
                self::fail('deleteBlock() redirects.');
            } catch (\RuntimeException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    /**
     * Runs the check on a Blocksadmin whose helper's redirect() throws with the message, so the
     * exit after it is never reached.
     *
     * @param list<string> $outcomes
     */
    private function check(array $outcomes): void
    {
        $helper = $this->createStub(Helper::class);
        $helper->method('redirect')->willReturnCallback(static function (string $url, int $time, string $message): never {
            throw new \RuntimeException($message);
        });
        $admin = (new \ReflectionClass(Blocksadmin::class))->newInstanceWithoutConstructor();
        $admin->helper = $helper;
        (new \ReflectionMethod(Blocksadmin::class, 'assertPermissionsSaved'))->invoke($admin, $outcomes);
    }
}
