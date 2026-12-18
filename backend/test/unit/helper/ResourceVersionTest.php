<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class ResourceVersionTest extends TestCase {
  function test_addTo() {
    $versioned = ResourceVersion::addTo('Resource/lv_bsp_02.vocs', 1797596880);
    static::assertSame('v1797596880/Resource/lv_bsp_02.vocs', $versioned);
  }

  function test_removeFrom() {
    $path = ResourceVersion::removeFrom('v1797596880/Resource/lv_bsp_02.vocs');
    static::assertSame('Resource/lv_bsp_02.vocs', $path);
    static::assertSame('Resource/lv_bsp_02.vocs', ResourceVersion::removeFrom('Resource/lv_bsp_02.vocs'));
    static::assertSame('Resource/v1/x.html', ResourceVersion::removeFrom('Resource/v1/x.html'));
    static::assertSame('vx/Resource/x.html', ResourceVersion::removeFrom('vx/Resource/x.html'));
  }
}
