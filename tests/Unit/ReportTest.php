<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tests\Unit;

use Catlyn\AiAssistantBundle\Export\ExportStore;
use Catlyn\AiAssistantBundle\Export\ReportWriter;
use Catlyn\AiAssistantBundle\Llm\ModelReply;
use Catlyn\AiAssistantBundle\Llm\ToolCall;
use Catlyn\AiAssistantBundle\Tests\Support\Fixtures;
use Catlyn\AiAssistantBundle\Tests\Support\ScriptedModel;
use PHPUnit\Framework\TestCase;

final class ReportTest extends TestCase
{
    public function testCsvGuardsAgainstFormulas(): void
    {
        $file = (new ReportWriter())->write('csv', 'Shoes', [
            ['id' => 1, 'name' => '=HYPERLINK("http://x")', 'price' => 9.5, 'active' => true],
        ]);
        self::assertStringStartsWith("\xEF\xBB\xBF", $file['content']);
        self::assertStringContainsString("'=HYPERLINK", $file['content']);
        self::assertStringContainsString('Yes', $file['content']);
        self::assertMatchesRegularExpression('/^shoes-\d{4}-\d{2}-\d{2}-\d{6}\.csv$/', $file['filename']);
    }

    public function testPdfRenders(): void
    {
        if (!ReportWriter::supports('pdf')) {
            self::markTestSkipped('dompdf is not installed');
        }
        $file = (new ReportWriter())->write('pdf', 'Shoes', [['id' => 1, 'name' => 'Trail Runner', 'price' => 89.9]], ['generated' => 'test']);
        self::assertStringStartsWith('%PDF', $file['content']);
    }

    public function testCell(): void
    {
        self::assertSame('2.5 kg', ReportWriter::cell(['value' => 2.5, 'unit' => 'kg']));
        self::assertSame('a, b', ReportWriter::cell(['a', 'b']));
        self::assertNull(ReportWriter::cell(null));
    }

    public function testExportIsBoundToItsUser(): void
    {
        $dir = sys_get_temp_dir() . '/cai-export-' . bin2hex(random_bytes(4));
        $store = new ExportStore($dir);
        $token = $store->save(7, 'shoes.csv', 'text/csv', 'id,name');
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $token);
        self::assertNull($store->open($token, 8));
        self::assertNull($store->open(str_repeat('a', 32), 7));
        $file = $store->open($token, 7);
        self::assertSame('shoes.csv', $file['filename']);
        self::assertSame('id,name', file_get_contents($file['path']));
    }

    public function testExportToolMakesADownload(): void
    {
        $f = new Fixtures(['policy' => ['hiddenFields' => ['costPrice']]]);
        $f->model = new ScriptedModel([
            new ModelReply('', [new ToolCall('t1', 'export_report', ['class' => 'Product', 'format' => 'csv', 'title' => 'All shoes'])], ModelReply::TOOL_USE),
            new ModelReply('Your report is ready.', [], ModelReply::END),
        ]);
        $reply = $f->assistant()->chat($f->actor(), 'Export all shoes as CSV')->toArray();
        $d = $reply['displays'][0];
        self::assertSame('export', $d['type']);
        self::assertSame(2, $d['rows']);
        $file = $f->exports->open($d['token'], 7);
        $csv = file_get_contents($file['path']);
        self::assertStringContainsString('Trail Runner', $csv);
        self::assertStringNotContainsString('costPrice', $csv);
        self::assertStringNotContainsString('41', $csv);
    }

    public function testDisallowedFormatIsRefused(): void
    {
        $f = new Fixtures(['policy' => ['reportFormats' => ['csv']]]);
        $f->model = new ScriptedModel([
            new ModelReply('', [new ToolCall('t1', 'export_report', ['class' => 'Product', 'format' => 'pdf'])], ModelReply::TOOL_USE),
            new ModelReply('PDF is not allowed.', [], ModelReply::END),
        ]);
        $reply = $f->assistant()->chat($f->actor(), 'PDF please')->toArray();
        self::assertSame([], $reply['displays']);
        self::assertTrue($f->model->toolResults[0][0]['isError']);
    }
}
