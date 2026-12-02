-- Per-user removal of archived conversations. Message history remains intact for retention and the other participant.
CREATE TABLE IF NOT EXISTS `conversation_user_state` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `thread_key` varchar(80) NOT NULL,
  `deleted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`, `thread_key`),
  CONSTRAINT `conversation_user_state_user_fk` FOREIGN KEY (`user_id`) REFERENCES `uinfo` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
