-- Duplicate checks on upload look up groups by name in all workspaces (WorkspaceDAO::findTakenGlobalIds()).
CREATE INDEX logins_group_name_idx ON logins (group_name);
