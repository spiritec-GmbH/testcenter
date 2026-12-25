import { Test, TestingModule } from '@nestjs/testing';
import { TestSessionChange } from 'testcenter-common/interfaces/test-session-change.interface';
import { TestSessionController } from './test-session.controller';
import { TestSessionService } from './test-session.service';

let testSessionController : TestSessionController;

describe('testSessionController Get', () => {
  const mockSessionChange1 : TestSessionChange = {
    personId: 3,
    groupName: 'group string',
    personLabel: 'valid personLabel1',
    testState: {},
    testId: 4,
    unitState: {},
    timestamp: 12.30
  };

  const mockSessionChange2 : TestSessionChange = {
    personId: 6,
    groupName: 'group string',
    personLabel: 'valid personLabel2',
    testState: {},
    testId: 19,
    unitState: {},
    timestamp: 13.30
  };

  const mockSessionChange4 : TestSessionChange = {
    personId: 123,
    groupName: 'group string',
    personLabel: 'valid personLabel4',
    testState: {},
    testId: 19,
    unitState: {},
    timestamp: 13.30
  };

  const sessionChangesList = [mockSessionChange1, mockSessionChange2, mockSessionChange4];

  const mockTestSessionservice = {
    getTestSessions: jest.fn(() => sessionChangesList)
  };

  beforeEach(async () => {
    const module: TestingModule = await Test.createTestingModule({
      controllers: [TestSessionController],
      providers: [TestSessionService]
    }).overrideProvider(TestSessionService).useValue(mockTestSessionservice).compile();

    testSessionController = module.get<TestSessionController>(TestSessionController);
  });

  it('should return a list of sessionChanges', () => {
    expect(testSessionController.getTestSessions()).toStrictEqual(sessionChangesList);
  });
});
