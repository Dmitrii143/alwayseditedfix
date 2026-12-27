<?php
/**
 * mirtayna/alwayseditedfix
 *
 * Восстанавливает блок «Отредактировано» (EDITED_MESSAGE / EDIT_REASON)
 * на ЧПУ-страницах тем, которые рендерит phpBB SEO Framework Lite
 * (Controller/TopicController.php) — там ядровый блок «Editing information»
 * не собирается.
 *
 * @license GPL-2.0-only
 */

namespace mirtayna\alwayseditedfix\event;

use phpbb\config\config;
use phpbb\db\driver\driver_interface;
use phpbb\user;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class listener implements EventSubscriberInterface
{
	/** @var array<int, string> кэш имён/ссылок редакторов в пределах запроса */
	private array $editor_cache = [];

	public function __construct(
		private readonly driver_interface $db,
		private readonly user $user,
		private readonly config $config,
	) {
	}

	public static function getSubscribedEvents(): array
	{
		return [
			'core.viewtopic_modify_post_row' => 'restore_edited_info',
		];
	}

	/**
	 * Собирает EDITED_MESSAGE / EDIT_REASON по логике ядрового viewtopic.php.
	 */
	public function restore_edited_info($event): void
	{
		$row      = $event['row'] ?? [];
		$post_row = $event['post_row'] ?? [];

		// Ядро (нативный viewtopic.php) или другое расширение уже заполнили блок — не вмешиваемся.
		if (!empty($post_row['EDITED_MESSAGE']) || !empty($post_row['EDIT_REASON'])) {
			return;
		}

		$edit_count  = (int) ($row['post_edit_count'] ?? 0);
		$edit_reason = (string) ($row['post_edit_reason'] ?? '');
		$edit_time   = (int) ($row['post_edit_time'] ?? 0);
		$edit_user   = (int) ($row['post_edit_user'] ?? 0);

		// Условие ядра: блок выводится при наличии причины правки
		// либо при включённом «Показать время последнего изменения» и хотя бы одной правке.
		if ($edit_reason === '' && !($edit_count > 0 && !empty($this->config['display_last_edited']))) {
			return;
		}

		$poster_id = (int) ($event['poster_id'] ?? ($row['user_id'] ?? 0));

		// Кто правил: сам автор поста или другой пользователь (модератор/админ)?
		if ($edit_user === 0 || $edit_user === $poster_id) {
			$display_username = (string) ($post_row['POST_AUTHOR_FULL'] ?? '');
		}
		else {
			$display_username = $this->get_username_full($edit_user);
			if ($display_username === '')
			{
				// Редактор удалён — не падаем, показываем без имени (как мягкий фолбэк).
				$display_username = (string) ($post_row['POST_AUTHOR_FULL'] ?? '');
			}
		}

		$post_row['EDITED_MESSAGE'] = $this->user->lang(
			'EDITED_TIMES_TOTAL',
			$edit_count,
			$display_username,
			$this->user->format_date($edit_time, false, true)
		);
		$post_row['EDIT_REASON'] = $edit_reason;

		$event['post_row'] = $post_row;
	}

	/**
	 * «Полная» ссылка на профиль редактора: как get_username_string('full', ...) в ядре.
	 */
	private function get_username_full(int $user_id): string
	{
		if (isset($this->editor_cache[$user_id])) {
			return $this->editor_cache[$user_id];
		}

		$sql = 'SELECT user_id, username, user_colour
			FROM ' . USERS_TABLE . '
			WHERE user_id = ' . $user_id;
		$result = $this->db->sql_query_limit($sql, 1);
		$data = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$data) {
			return $this->editor_cache[$user_id] = '';
		}

		return $this->editor_cache[$user_id] = get_username_string(
			'full',
			(int) $data['user_id'],
			(string) $data['username'],
			(string) $data['user_colour']
		);
	}
}
