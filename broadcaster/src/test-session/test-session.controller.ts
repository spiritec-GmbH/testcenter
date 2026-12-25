import { Controller, Get } from '@nestjs/common';
import { TestSessionChange } from 'testcenter-common/interfaces/test-session-change.interface';
import { TestSessionService } from './test-session.service';

@Controller()
export class TestSessionController {
  constructor(
    private readonly dataService: TestSessionService
  ) {}

  @Get('/test-sessions')
  getTestSessions(): TestSessionChange[] {
    return this.dataService.getTestSessions();
  }
}
