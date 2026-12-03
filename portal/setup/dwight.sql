-- Dwight: complete database structure (fresh install)
-- Create an empty `dwight` database, select it in phpMyAdmin → SQL tab, and run this file.
-- Structure only, no data. It never drops anything: on an existing database it
-- stops at the first table that already exists.
--
-- Tables
--   dwight-admins               portal users (moderators) and the Dwight bot account (empty Hash)
--   dwight-login-attempts       failed portal logins, for the brute-force limit (kept 1 day)
--   dwight-overseen-groups      groups Dwight moderates (one platform ID column per platform)
--   dwight-overseen-users       platform accounts (one platform ID column per platform)
--   dwight-pseudo-users         one person behind several accounts (repeat offenders only)
--   dwight-offending-messages   messages that caused a sanction
--   dwight-bans / -mutes / -warns   sanctions, same structure
--
-- Sanction scope: G global, P every place on one platform (Platform set), L one group.
-- Redaction (GDPR): Redacted/RedactionReason/RedactedAt; an erased account with
-- sanctions still active keeps only TelegramUIDHash (HMAC-SHA256, key outside the DB).

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE `dwight-admins` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `UUID` text NOT NULL,
  `Username` varchar(64) NOT NULL,
  `Hash` text NOT NULL,
  `UsesOTP` tinyint(1) NOT NULL DEFAULT 0,
  `OTPCode` text DEFAULT NULL,
  `Privileges` text NOT NULL DEFAULT 'A',
  `IsActive` tinyint(1) NOT NULL DEFAULT 1,
  `TelegramUID` bigint(20) DEFAULT NULL,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `Username` (`Username`),
  UNIQUE KEY `TelegramUID` (`TelegramUID`),
  UNIQUE KEY `dwight-admin-uuid` (`UUID`) USING HASH
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `dwight-bans` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `UUID` text NOT NULL,
  `Scope` char(2) NOT NULL DEFAULT 'L' COMMENT 'G global, P every place on one platform, L one group',
  `Platform` varchar(16) DEFAULT NULL COMMENT 'For Scope P: telegram, discord, minecraftâ€¦',
  `Reason` text NOT NULL,
  `State` char(2) NOT NULL DEFAULT 'A',
  `IssuedByDwightAutomation` tinyint(1) NOT NULL DEFAULT 0,
  `AutomationID` int(11) DEFAULT NULL,
  `IssuedByModerator` tinyint(1) NOT NULL DEFAULT 0,
  `ModeratorID` int(11) NOT NULL,
  `IssuedAt` timestamp NOT NULL DEFAULT current_timestamp(),
  `ExpiresAt` timestamp NULL DEFAULT NULL,
  `RevokedByDwightAutomation` tinyint(1) NOT NULL DEFAULT 0,
  `RevocatingAutomationID` int(11) DEFAULT NULL,
  `RevokedByModerator` tinyint(1) NOT NULL DEFAULT 0,
  `RevocatingModeratorID` int(11) DEFAULT NULL,
  `RevokeReason` text DEFAULT NULL,
  `RevokedAt` timestamp NULL DEFAULT NULL,
  `BannedUserID` int(11) NOT NULL,
  `OffendingMessage` int(11) DEFAULT NULL,
  `GroupID` int(11) DEFAULT NULL,
  `IsDM` tinyint(1) NOT NULL DEFAULT 0,
  `TelegramExecutionXcheck` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `dwight-ban-uuid` (`UUID`) USING HASH,
  KEY `AutomationID` (`AutomationID`),
  KEY `ModeratorID` (`ModeratorID`),
  KEY `RevocatingAutomationID` (`RevocatingAutomationID`),
  KEY `RevocatingModeratorID` (`RevocatingModeratorID`),
  KEY `BannedUserID` (`BannedUserID`),
  KEY `GroupID` (`GroupID`),
  KEY `OffendingMessage` (`OffendingMessage`),
  CONSTRAINT `dwight-bans_ibfk_1` FOREIGN KEY (`ModeratorID`) REFERENCES `dwight-admins` (`ID`),
  CONSTRAINT `dwight-bans_ibfk_2` FOREIGN KEY (`RevocatingModeratorID`) REFERENCES `dwight-admins` (`ID`),
  CONSTRAINT `dwight-bans_ibfk_3` FOREIGN KEY (`BannedUserID`) REFERENCES `dwight-overseen-users` (`ID`),
  CONSTRAINT `dwight-bans_ibfk_4` FOREIGN KEY (`GroupID`) REFERENCES `dwight-overseen-groups` (`ID`),
  CONSTRAINT `dwight-bans_ibfk_5` FOREIGN KEY (`OffendingMessage`) REFERENCES `dwight-offending-messages` (`ID`),
  CONSTRAINT `ban-scope-valid` CHECK (`Scope` in ('G','P','L')),
  CONSTRAINT `ban-platform-scope-has-platform` CHECK (`Scope` <> 'P' or `Platform` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `dwight-login-attempts` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `Username` varchar(64) NOT NULL,
  `IP` varchar(45) NOT NULL,
  `AttemptedAt` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`ID`),
  KEY `Username` (`Username`,`AttemptedAt`),
  KEY `IP` (`IP`,`AttemptedAt`),
  KEY `AttemptedAt` (`AttemptedAt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `dwight-mutes` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `UUID` text NOT NULL,
  `Scope` char(2) NOT NULL DEFAULT 'L' COMMENT 'G global, P every place on one platform, L one group',
  `Platform` varchar(16) DEFAULT NULL COMMENT 'For Scope P: telegram, discord, minecraftâ€¦',
  `Reason` text NOT NULL,
  `State` char(2) NOT NULL DEFAULT 'A',
  `IssuedByDwightAutomation` tinyint(1) NOT NULL DEFAULT 0,
  `AutomationID` int(11) DEFAULT NULL,
  `IssuedByModerator` tinyint(1) NOT NULL DEFAULT 0,
  `ModeratorID` int(11) NOT NULL,
  `IssuedAt` timestamp NOT NULL DEFAULT current_timestamp(),
  `ExpiresAt` timestamp NULL DEFAULT NULL,
  `RevokedByDwightAutomation` tinyint(1) NOT NULL DEFAULT 0,
  `RevocatingAutomationID` int(11) DEFAULT NULL,
  `RevokedByModerator` tinyint(1) NOT NULL DEFAULT 0,
  `RevocatingModeratorID` int(11) DEFAULT NULL,
  `RevokeReason` text DEFAULT NULL,
  `RevokedAt` timestamp NULL DEFAULT NULL,
  `MutedUserID` int(11) NOT NULL,
  `OffendingMessage` int(11) DEFAULT NULL,
  `GroupID` int(11) DEFAULT NULL,
  `IsDM` tinyint(1) NOT NULL DEFAULT 0,
  `TelegramExecutionXcheck` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `dwight-mute-uuid` (`UUID`) USING HASH,
  KEY `AutomationID` (`AutomationID`),
  KEY `ModeratorID` (`ModeratorID`),
  KEY `RevocatingAutomationID` (`RevocatingAutomationID`),
  KEY `RevocatingModeratorID` (`RevocatingModeratorID`),
  KEY `GroupID` (`GroupID`),
  KEY `OffendingMessage` (`OffendingMessage`),
  KEY `MutedUserID` (`MutedUserID`) USING BTREE,
  CONSTRAINT `dwight-mutes_ibfk_1` FOREIGN KEY (`ModeratorID`) REFERENCES `dwight-admins` (`ID`),
  CONSTRAINT `dwight-mutes_ibfk_2` FOREIGN KEY (`RevocatingModeratorID`) REFERENCES `dwight-admins` (`ID`),
  CONSTRAINT `dwight-mutes_ibfk_3` FOREIGN KEY (`MutedUserID`) REFERENCES `dwight-overseen-users` (`ID`),
  CONSTRAINT `dwight-mutes_ibfk_4` FOREIGN KEY (`GroupID`) REFERENCES `dwight-overseen-groups` (`ID`),
  CONSTRAINT `dwight-mutes_ibfk_5` FOREIGN KEY (`OffendingMessage`) REFERENCES `dwight-offending-messages` (`ID`),
  CONSTRAINT `mute-scope-valid` CHECK (`Scope` in ('G','P','L')),
  CONSTRAINT `mute-platform-scope-has-platform` CHECK (`Scope` <> 'P' or `Platform` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `dwight-offending-messages` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `UUID` text NOT NULL,
  `Body` text DEFAULT NULL,
  `SenderUser` int(11) NOT NULL,
  `Redacted` tinyint(1) NOT NULL DEFAULT 0,
  `RedactionReason` text DEFAULT NULL,
  `RedactedAt` timestamp NULL DEFAULT NULL,
  `GroupID` int(11) DEFAULT NULL,
  `TelegramID` int(11) DEFAULT NULL,
  `TelegramChatID` bigint(20) DEFAULT NULL,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `dwight-offending-message-uuid` (`UUID`) USING HASH,
  KEY `SenderUser` (`SenderUser`),
  KEY `GroupID` (`GroupID`),
  CONSTRAINT `dwight-offending-messages_ibfk_1` FOREIGN KEY (`SenderUser`) REFERENCES `dwight-overseen-users` (`ID`),
  CONSTRAINT `dwight-offending-messages_ibfk_2` FOREIGN KEY (`GroupID`) REFERENCES `dwight-overseen-groups` (`ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `dwight-overseen-groups` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `UUID` text NOT NULL,
  `Name` text NOT NULL,
  `IsActive` tinyint(1) NOT NULL DEFAULT 1,
  `Redacted` tinyint(1) NOT NULL DEFAULT 0,
  `RedactionReason` text DEFAULT NULL,
  `RedactedAt` timestamp NULL DEFAULT NULL,
  `TelegramID` bigint(20) DEFAULT NULL,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `TelegramID` (`TelegramID`),
  UNIQUE KEY `dwight-overseengroup-uuid` (`UUID`) USING HASH
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `dwight-overseen-users` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `UUID` text NOT NULL,
  `FriendlyName` text NOT NULL,
  `Redacted` tinyint(1) NOT NULL DEFAULT 0,
  `RedactionReason` text DEFAULT NULL,
  `RedactedAt` timestamp NULL DEFAULT NULL,
  `TelegramUID` bigint(20) DEFAULT NULL,
  `TelegramAtUsername` text DEFAULT NULL,
  `TelegramUIDHash` char(64) DEFAULT NULL COMMENT 'HMAC-SHA256 of TelegramUID, kept instead of it after redaction',
  `PseudoID` int(11) DEFAULT NULL COMMENT 'The pseudo user (person) this account belongs to, if linked',
  `IsPseudo` tinyint(1) GENERATED ALWAYS AS (`PseudoID` is not null) VIRTUAL,
  `PseudoLinkedBy` int(11) DEFAULT NULL COMMENT 'Admin who linked it (the Dwight row for automations)',
  `PseudoLinkedAt` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `TelegramUID` (`TelegramUID`),
  UNIQUE KEY `TelegramUIDHash` (`TelegramUIDHash`),
  UNIQUE KEY `dwight-overseen-user-uuid` (`UUID`) USING HASH,
  KEY `PseudoID` (`PseudoID`),
  KEY `PseudoLinkedBy` (`PseudoLinkedBy`),
  CONSTRAINT `dwight-overseen-users_ibfk_1` FOREIGN KEY (`PseudoID`) REFERENCES `dwight-pseudo-users` (`ID`),
  CONSTRAINT `dwight-overseen-users_ibfk_2` FOREIGN KEY (`PseudoLinkedBy`) REFERENCES `dwight-admins` (`ID`),
  CONSTRAINT `overseen-user-has-id` CHECK (`TelegramUID` is not null or `TelegramUIDHash` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `dwight-pseudo-users` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `UUID` char(36) NOT NULL,
  `Name` text NOT NULL COMMENT 'Neutral label chosen by the moderator, e.g. "Repeat offender, Nov 2026"',
  `MergedInto` int(11) DEFAULT NULL COMMENT 'Set when merged into another pseudo user; this row is then kept only for history',
  `CreatedBy` int(11) DEFAULT NULL,
  `CreatedAt` timestamp NOT NULL DEFAULT current_timestamp(),
  `Redacted` tinyint(1) NOT NULL DEFAULT 0,
  `RedactionReason` text DEFAULT NULL,
  `RedactedAt` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `UUID` (`UUID`),
  KEY `MergedInto` (`MergedInto`),
  KEY `CreatedBy` (`CreatedBy`),
  CONSTRAINT `dwight-pseudo-users_ibfk_1` FOREIGN KEY (`MergedInto`) REFERENCES `dwight-pseudo-users` (`ID`),
  CONSTRAINT `dwight-pseudo-users_ibfk_2` FOREIGN KEY (`CreatedBy`) REFERENCES `dwight-admins` (`ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `dwight-warns` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `UUID` text NOT NULL,
  `Scope` char(2) NOT NULL DEFAULT 'L' COMMENT 'G global, P every place on one platform, L one group',
  `Platform` varchar(16) DEFAULT NULL COMMENT 'For Scope P: telegram, discord, minecraftâ€¦',
  `Reason` text NOT NULL,
  `State` char(2) NOT NULL DEFAULT 'A',
  `IssuedByDwightAutomation` tinyint(1) NOT NULL DEFAULT 0,
  `AutomationID` int(11) DEFAULT NULL,
  `IssuedByModerator` tinyint(1) NOT NULL DEFAULT 0,
  `ModeratorID` int(11) NOT NULL,
  `IssuedAt` timestamp NOT NULL DEFAULT current_timestamp(),
  `ExpiresAt` timestamp NULL DEFAULT NULL,
  `RevokedByDwightAutomation` tinyint(1) NOT NULL DEFAULT 0,
  `RevocatingAutomationID` int(11) DEFAULT NULL,
  `RevokedByModerator` tinyint(1) NOT NULL DEFAULT 0,
  `RevocatingModeratorID` int(11) DEFAULT NULL,
  `RevokeReason` text DEFAULT NULL,
  `RevokedAt` timestamp NULL DEFAULT NULL,
  `WarnedUserID` int(11) NOT NULL,
  `OffendingMessage` int(11) DEFAULT NULL,
  `GroupID` int(11) DEFAULT NULL,
  `IsDM` tinyint(1) NOT NULL DEFAULT 0,
  `TelegramExecutionXcheck` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`ID`),
  UNIQUE KEY `dwight-warn-uuid` (`UUID`) USING HASH,
  KEY `AutomationID` (`AutomationID`),
  KEY `ModeratorID` (`ModeratorID`),
  KEY `RevocatingAutomationID` (`RevocatingAutomationID`),
  KEY `RevocatingModeratorID` (`RevocatingModeratorID`),
  KEY `GroupID` (`GroupID`),
  KEY `OffendingMessage` (`OffendingMessage`),
  KEY `WarnedUserID` (`WarnedUserID`) USING BTREE,
  CONSTRAINT `dwight-warns_ibfk_1` FOREIGN KEY (`WarnedUserID`) REFERENCES `dwight-overseen-users` (`ID`),
  CONSTRAINT `dwight-warns_ibfk_2` FOREIGN KEY (`GroupID`) REFERENCES `dwight-overseen-groups` (`ID`),
  CONSTRAINT `dwight-warns_ibfk_3` FOREIGN KEY (`ModeratorID`) REFERENCES `dwight-admins` (`ID`),
  CONSTRAINT `dwight-warns_ibfk_4` FOREIGN KEY (`RevocatingModeratorID`) REFERENCES `dwight-admins` (`ID`),
  CONSTRAINT `dwight-warns_ibfk_5` FOREIGN KEY (`OffendingMessage`) REFERENCES `dwight-offending-messages` (`ID`),
  CONSTRAINT `warn-scope-valid` CHECK (`Scope` in ('G','P','L')),
  CONSTRAINT `warn-platform-scope-has-platform` CHECK (`Scope` <> 'P' or `Platform` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET FOREIGN_KEY_CHECKS = 1;
