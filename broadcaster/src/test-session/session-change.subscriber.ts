import {
  Injectable, Logger, OnModuleDestroy, OnModuleInit
} from '@nestjs/common';
import Redis from 'ioredis';
import { isSessionChangeArray } from 'testcenter-common/interfaces/test-session-change.interface';
import { TestSessionService } from './test-session.service';

/** the channel the backend publishes every change of a test session on, as an array of TestSessionChange */
export const SESSION_CHANGES_CHANNEL = 'broadcaster:session-changes';

/**
 * Receives the session changes from the backend through Redis pub/sub. The backend publishes them instead of calling
 * the broadcaster, so the requests of the test takers do not wait for the broadcaster. Changes published while this
 * is not subscribed are lost; ioredis reconnects and subscribes again by itself.
 */
@Injectable()
export class SessionChangeSubscriber implements OnModuleInit, OnModuleDestroy {
  constructor(private readonly testSessionService: TestSessionService) {}

  private readonly logger = new Logger(SessionChangeSubscriber.name);

  private redis: Redis | null = null;

  onModuleInit(): void {
    const host = process.env.REDIS_HOST;
    if (!host) {
      this.logger.error('REDIS_HOST is not set: group monitors will not get changes of test sessions');
      return;
    }

    this.redis = new Redis({
      host,
      port: Number(process.env.REDIS_PORT || 6379),
      password: process.env.REDIS_PASSWORD || undefined
    });
    this.redis.on('error', (error: Error) => this.logger.error(`Redis: ${error.message}`));
    this.redis.on('message', (channel: string, message: string) => this.receive(message));
    // not awaited: while Redis is unreachable, the broadcaster still has to serve its other endpoints
    this.redis.subscribe(SESSION_CHANGES_CHANNEL)
      .catch((error: Error) => this.logger.error(`Could not subscribe: ${error.message}`));
  }

  async onModuleDestroy(): Promise<void> {
    await this.redis?.quit();
  }

  receive(message: string): void {
    let sessionChanges: unknown = null;
    try {
      sessionChanges = JSON.parse(message);
    } catch {
      // handled as invalid below
    }
    if (!isSessionChangeArray(sessionChanges)) {
      this.logger.warn(`not session data: ${message}`);
      return;
    }
    this.testSessionService.applySessionChanges(sessionChanges);
  }
}
