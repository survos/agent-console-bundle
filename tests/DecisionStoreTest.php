<?php

declare(strict_types=1);

namespace Survos\AgentConsoleBundle\Tests;

use PHPUnit\Framework\TestCase;
use Survos\AgentConsoleBundle\DecisionStore;

final class DecisionStoreTest extends TestCase
{
    private const string JSON = <<<'JSON'
    {"version":"1.0","createSurface":{
        "surfaceId":"demo","catalogId":"https://a2ui.org/specification/v1_0/catalogs/basic/catalog.json",
        "components":[
            {"id":"root","component":"Column","children":["pick","edit","send"]},
            {"id":"pick","component":"ChoicePicker","variant":"mutuallyExclusive","label":"Color",
             "options":[{"label":"Red","value":"red"},{"label":"Blue","value":"blue"}],"value":{"@path":"/color"}},
            {"id":"edit","component":"TextField","label":"Note","value":{"@path":"/note"}},
            {"id":"send","component":"Button","child":"caption","action":{"event":{"name":"save",
             "context":{"choice":{"@path":"/color"},"text":{"@path":"/note"}}}}},
            {"id":"caption","component":"Text","text":"Send"}
        ],"dataModel":{"color":["red"],"note":""}
    }}
    JSON;

    private string $dir;
    private DecisionStore $store;
    private string $token;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/console-'.bin2hex(random_bytes(8));
        $this->store = new DecisionStore($this->dir);
        $this->token = $this->store->session('first');
    }

    protected function tearDown(): void
    {
        unset($this->store);
        unlink($this->dir.'/sessions.sqlite');
        rmdir($this->dir);
    }

    public function testReconnectAndHistory(): void
    {
        $id = $this->store->enqueue($this->token, self::JSON);
        $other = $this->store->session('second');
        self::assertFalse($this->store->resolve($other, $id, null));
        $browser = new DecisionStore($this->dir);
        self::assertSame($this->token, $browser->session('first'));
        self::assertTrue($browser->resolve($this->token, $id, ['color' => ['blue'], 'note' => 'Test']));
        self::assertFalse($browser->resolve($this->token, $id, null));
        self::assertSame(['blue'], $this->store->wait($this->token, $id)['action']['context']['choice']);
        $next = $this->store->enqueue($this->token, self::JSON);
        $view = $browser->snapshot($this->token);
        self::assertSame($next, $view['question']['id']);
        self::assertSame(['Color', 'Blue'], $view['history'][0]['answers'][0]);
        self::assertTrue($browser->resolve($this->token, $next, null));
        self::assertNull($this->store->wait($this->token, $next));
        self::assertSame(['cancelled', 'answered'], array_column($browser->snapshot($this->token)['history'], 'state'));
        self::assertSame([], $browser->snapshot($other)['history']);
    }

    public function testInvalidOptionLeavesQuestionOpen(): void
    {
        $id = $this->store->enqueue($this->token, self::JSON);
        $this->expectException(\InvalidArgumentException::class);
        try {
            $this->store->resolve($this->token, $id, ['color' => ['unknown'], 'note' => 'Test']);
        } finally {
            self::assertSame($id.'-pending', $this->store->version($this->token));
        }
    }

    public function testConcurrentQuestionRejected(): void
    {
        $this->store->enqueue($this->token, self::JSON);
        $this->expectException(\RuntimeException::class);
        $this->store->enqueue($this->token, self::JSON);
    }

    public function testExpiredQuestionRejectsStaleAnswer(): void
    {
        $id = $this->store->enqueue($this->token, self::JSON);
        (new \PDO('sqlite:'.$this->dir.'/sessions.sqlite'))->exec('UPDATE questions SET expires=0');
        self::assertFalse($this->store->resolve($this->token, $id, null));
        self::assertSame($id.'-expired', $this->store->version($this->token));
        $this->expectException(\RuntimeException::class);
        $this->store->wait($this->token, $id);
    }
}
