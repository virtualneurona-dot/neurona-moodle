<?php
namespace local_neuronacert\privacy;

defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * The certificates belong to the students: they can be exported and deleted.
 */
class provider implements \core_privacy\local\metadata\provider, \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider {

    const T = 'local_neuronacert_issue';

    public static function get_metadata(collection $c): collection {
        $c->add_database_table(self::T, ['userid' => 'privacy:userid', 'courseid' => 'privacy:courseid', 'code' => 'privacy:code',
            'number' => 'privacy:number', 'data' => 'privacy:data', 'timecreated' => 'privacy:timecreated'], 'privacy:issue');
        $c->add_database_table('local_neuronacert_inbox', ['userid' => 'privacy:userid', 'cedula' => 'privacy:cedula',
            'holder' => 'privacy:holder'], 'privacy:inbox');
        $c->add_subsystem_link('core_files', [], 'privacy:files');
        return $c;
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        if ($DB->record_exists(self::T, ['userid' => $userid]) || $DB->record_exists('local_neuronacert_inbox', ['userid' => $userid])) {
            $list->add_system_context();
        }
        return $list;
    }

    public static function get_users_in_context(userlist $list) {
        if ($list->get_context()->contextlevel == CONTEXT_SYSTEM) {
            $list->add_from_sql('userid', 'SELECT userid FROM {' . self::T . '}', []);
            $list->add_from_sql('userid', 'SELECT userid FROM {local_neuronacert_inbox} WHERE userid > 0', []);
        }
    }

    public static function export_user_data(approved_contextlist $list) {
        global $DB;
        $userid = $list->get_user()->id;
        foreach ($list->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_SYSTEM) {
                continue;
            }
            foreach ($DB->get_records(self::T, ['userid' => $userid]) as $r) {
                $path = [get_string('certificates', 'local_neuronacert'), $r->code];
                writer::with_context($context)->export_data($path, (object) ['code' => $r->code, 'number' => $r->number,
                    'hours' => $r->hours, 'data' => json_decode((string) $r->data), 'timecreated' => userdate($r->timecreated)])
                    ->export_area_files($path, 'local_neuronacert', 'pdf', $r->id);
            }
        }
    }

    protected static function delete(array $where): void {
        global $DB;
        $fs = get_file_storage();
        foreach (['pdf' => self::T, 'inbox' => 'local_neuronacert_inbox'] as $area => $table) {
            foreach ($DB->get_records($table, $where, '', 'id') as $r) {
                $fs->delete_area_files(SYSCONTEXTID, 'local_neuronacert', $area, $r->id);
            }
            $DB->delete_records($table, $where);
        }
    }

    public static function delete_data_for_all_users_in_context(\context $context) {
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            self::delete([]);
        }
    }

    public static function delete_data_for_user(approved_contextlist $list) {
        foreach ($list->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                self::delete(['userid' => $list->get_user()->id]);
            }
        }
    }

    public static function delete_data_for_users(approved_userlist $list) {
        if ($list->get_context()->contextlevel == CONTEXT_SYSTEM) {
            foreach ($list->get_userids() as $id) {
                self::delete(['userid' => $id]);
            }
        }
    }
}
