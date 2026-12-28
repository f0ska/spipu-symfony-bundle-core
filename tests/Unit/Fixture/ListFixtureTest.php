<?php

declare(strict_types=1);

namespace Spipu\CoreBundle\Tests\Unit\Fixture;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spipu\CoreBundle\Fixture\FixtureInterface;
use Spipu\CoreBundle\Fixture\ListFixture;
use Symfony\Component\Console\Output\OutputInterface;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(ListFixture::class)]
class ListFixtureTest extends TestCase
{
    /**
     * @var string
     */
    private string $outputText = '';

    public function testLoad(): void
    {
        $outputMock = $this->createMock(OutputInterface::class);
        $outputMock->method('writeln')->willReturnCallback(
                function (mixed $text, int $options = 0): void {
                    $this->outputText .= $text . ',';
                }
        );

        $fixtureA = $this->createMock(FixtureInterface::class);
        $fixtureA->method('getCode')->willReturn('test_a');
        $fixtureA->method('getOrder')->willReturn(10);
        $fixtureA->expects($this->never())->method('remove');
        $fixtureA->expects($this->once())->method('load')->willReturnCallback(
                function (OutputInterface $output) {
                    $output->writeln('load_a');
                }
        );

        $fixtureB = $this->createMock(FixtureInterface::class);
        $fixtureB->method('getCode')->willReturn('test_b');
        $fixtureB->method('getOrder')->willReturn(30);
        $fixtureB->expects($this->never())->method('remove');
        $fixtureB->expects($this->once())->method('load')->willReturnCallback(
                function (OutputInterface $output) {
                    $output->writeln('load_b');
                }
        );

        $fixtureC = $this->createMock(FixtureInterface::class);
        $fixtureC->method('getCode')->willReturn('test_c');
        $fixtureC->method('getOrder')->willReturn(20);
        $fixtureC->expects($this->never())->method('remove');
        $fixtureC->expects($this->once())->method('load')->willReturnCallback(
                function (OutputInterface $output) {
                    $output->writeln('load_c');
                }
        );

        $this->outputText = '';

        $service = new ListFixture([$fixtureA, $fixtureB, $fixtureC]);

        $this->assertSame($fixtureA, $service->get('test_a'));
        $this->assertSame($fixtureB, $service->get('test_b'));
        $this->assertSame($fixtureC, $service->get('test_c'));

        $service->load($outputMock);

        $this->assertSame("load_a,load_c,load_b,", $this->outputText);

        $this->expectException(\Exception::class);
        $service->get('wrong_code');
    }

    public function testRemove(): void
    {
        $outputMock = $this->createMock(OutputInterface::class);
        $outputMock->method('writeln')->willReturnCallback(
                function (mixed $text, int $options = 0): void {
                    $this->outputText .= $text . ',';
                }
        );

        $fixtureA = $this->createMock(FixtureInterface::class);
        $fixtureA->method('getCode')->willReturn('test_a');
        $fixtureA->method('getOrder')->willReturn(10);
        $fixtureA->expects($this->never())->method('load');
        $fixtureA->expects($this->once())->method('remove')->willReturnCallback(
                function (OutputInterface $output) {
                    $output->writeln('remove_a');
                }
        );

        $fixtureB = $this->createMock(FixtureInterface::class);
        $fixtureB->method('getCode')->willReturn('test_b');
        $fixtureB->method('getOrder')->willReturn(30);
        $fixtureB->expects($this->never())->method('load');
        $fixtureB->expects($this->once())->method('remove')->willReturnCallback(
                function (OutputInterface $output) {
                    $output->writeln('remove_b');
                }
        );

        $fixtureC = $this->createMock(FixtureInterface::class);
        $fixtureC->method('getCode')->willReturn('test_c');
        $fixtureC->method('getOrder')->willReturn(20);
        $fixtureC->expects($this->never())->method('load');
        $fixtureC->expects($this->once())->method('remove')->willReturnCallback(
                function (OutputInterface $output) {
                    $output->writeln('remove_c');
                }
        );

        $this->outputText = '';

        $service = new ListFixture([$fixtureA, $fixtureB, $fixtureC]);
        $service->remove($outputMock);

        $this->assertSame("remove_a,remove_c,remove_b,", $this->outputText);
    }
}
