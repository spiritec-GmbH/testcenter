import { Test, TestingModule } from '@nestjs/testing';
import { TestSessionChange } from 'testcenter-common/interfaces/test-session-change.interface';
import Redis from 'ioredis';
import { SESSION_CHANGES_CHANNEL, SessionChangeSubscriber } from './session-change.subscriber';
import { TestSessionService } from './test-session.service';

jest.mock('ioredis');

const RedisMock = Redis as unknown as jest.Mock;

const sessionChange: TestSessionChange = {
  personId: 3,
  groupName: 'group',
  personLabel: 'label',
  testState: {},
  testId: 4,
  unitState: {},
  timestamp: 12.30
};

describe('SessionChangeSubscriber', () => {
  const originalEnv = { ...process.env };
  const testSessionService = {
    applySessionChanges: jest.fn()
  };
  let redis: { on: jest.Mock; subscribe: jest.Mock; quit: jest.Mock };
  let module: TestingModule;

  const createModule = async (): Promise<SessionChangeSubscriber> => {
    module = await Test.createTestingModule({
      providers: [SessionChangeSubscriber, TestSessionService]
    }).overrideProvider(TestSessionService).useValue(testSessionService).compile();
    await module.init();
    return module.get<SessionChangeSubscriber>(SessionChangeSubscriber);
  };

  beforeEach(() => {
    jest.clearAllMocks();
    redis = {
      on: jest.fn(),
      subscribe: jest.fn(() => Promise.resolve(1)),
      quit: jest.fn(() => Promise.resolve('OK'))
    };
    RedisMock.mockImplementation(() => redis);
    process.env.REDIS_HOST = 'cache-server';
    process.env.REDIS_PORT = '6380';
    process.env.REDIS_PASSWORD = 'secret';
  });

  afterEach(async () => {
    await module.close();
    process.env = { ...originalEnv };
  });

  it('subscribes to the channel of the session changes', async () => {
    await createModule();

    expect(RedisMock).toHaveBeenCalledWith({ host: 'cache-server', port: 6380, password: 'secret' });
    expect(redis.subscribe).toHaveBeenCalledWith(SESSION_CHANGES_CHANNEL);
  });

  it('applies the session changes of a message', async () => {
    await createModule();
    const onMessage = (redis.on.mock.calls as [string, (channel: string, message: string) => void][])
      .find(([event]) => event === 'message')?.[1];

    onMessage?.(SESSION_CHANGES_CHANNEL, JSON.stringify([sessionChange]));

    expect(testSessionService.applySessionChanges).toHaveBeenCalledWith([sessionChange]);
  });

  it.each([
    ['no JSON', '{'],
    ['no array', JSON.stringify(sessionChange)],
    ['an entry without personId', JSON.stringify([{ ...sessionChange, personId: undefined }])],
    ['a null entry', JSON.stringify([null])]
  ])('ignores a message with %s', async (_, message) => {
    const subscriber = await createModule();

    subscriber.receive(message);

    expect(testSessionService.applySessionChanges).not.toHaveBeenCalled();
  });

  it('does not connect without REDIS_HOST', async () => {
    delete process.env.REDIS_HOST;

    await createModule();

    expect(RedisMock).not.toHaveBeenCalled();
  });

  it('closes the connection on shutdown', async () => {
    await createModule();

    await module.close();

    expect(redis.quit).toHaveBeenCalled();
  });
});
