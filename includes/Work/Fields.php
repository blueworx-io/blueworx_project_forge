<?php
/**
 * What a work item holds, and what each field will be needed for.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Work;

/**
 * #97: the field coverage the gates and reports depend on, in one place.
 *
 * The list matters more than it looks. Every requirement in
 * docs/architecture/workflow-state-machine.md has to resolve to a field that
 * exists, or a gate arrives at #105 with nothing to check and quietly passes.
 * So the fields are declared here with the stage that first demands each one,
 * and a test walks the gate specification against this list.
 *
 * Nothing here enforces anything yet. A field being "required at Up Next" is
 * recorded so #105 can enforce it; today it only shapes validation of what may
 * be written.
 */
final class Fields {

	/**
	 * The definition group. Client-editable until the item leaves Documentation
	 * Period (AUTH-2), which is why they are grouped rather than scattered.
	 */
	public const DEFINITION = array(
		'title',
		'problem',
		'scope',
		'non_goals',
		'requirements',
		'acceptance_criteria',
		'references',
		// Since 2026-09-19: the design link, how to test and its steps, and
		// the reference links. Images are their own column, written by the
		// upload route rather than by an edit.
		'design_url',
		'test_description',
		'test_steps',
		'links',
	);

	/**
	 * The accountability group: who does the work, who checks it, who ships it.
	 *
	 * These are the seats, and they are fields rather than a separate table
	 * because an item has exactly one of each. #112 turns them into authority —
	 * only the named Reviewer approves a review, only the named Deliverer
	 * confirms a release — so a seat left empty is not a tidiness problem, it is
	 * a transition nobody can make.
	 *
	 * The substitutes are the AUTH-4 route, assigned by a Primary administrator
	 * and no one else, and every use of one is marked on the changelog entry so
	 * "who actually approved this" survives the person being away.
	 */
	public const ACCOUNTABILITY = array(
		'primary_user_id',
		// #409. Optional: with nobody here, the task skips Design.
		'designer_id',
		'reviewer_id',
		'deliverer_id',
		'hours_primary',
		// #421. Only wanted when there is a designer.
		'hours_designer',
		'hours_review',
		'hours_delivery',
	);

	/**
	 * The planned hours, one per seat (#98).
	 *
	 * With the seats rather than with the plan, because "who is reviewing this"
	 * and "how long we said the review would take" are one conversation and are
	 * set by the same people. M7 plans capacity from these; without them it has
	 * a list of names and no idea what any of them costs.
	 *
	 * A named subset of ACCOUNTABILITY rather than a group of its own, so the
	 * permission question stays "may this person set the accountability fields"
	 * and does not become two questions that can drift apart.
	 */
	public const HOURS = array(
		'hours_primary',
		'hours_designer',
		'hours_review',
		'hours_delivery',
	);

	/**
	 * The substitute seats. Separated from the rest because who may set them is
	 * different: a Primary administrator only.
	 */
	public const SUBSTITUTES = array(
		'reviewer_substitute_id',
		'deliverer_substitute_id',
	);

	/**
	 * The planning group (WORK-3). Dates become mandatory at Up Next and not
	 * before — an idea with a due date is a guess wearing a commitment's
	 * clothes.
	 */
	public const PLANNING = array(
		'design_target',
		'planned_start',
		'planned_due',
		'review_target',
		'release_target',
		// #663. Ticked: each person's time runs along their stretch, not on a day.
		'spread_time',
		'priority',
	);

	/**
	 * The dates, one per person and in the order they have to keep (#513):
	 * designed by, delivered by, reviewed by, released by. Any may be empty;
	 * the set ones may not run backwards. The start is not among them: Forge
	 * sets it from the earliest (Work\StartDate).
	 */
	public const DATE_ORDER = array( 'design_target', 'planned_due', 'review_target', 'release_target' );

	/**
	 * The commercial group. Set at Triage; COMM-5 decides free-bug from whether
	 * we delivered the thing that broke.
	 */
	public const COMMERCIAL = array(
		'commercial_class',
		'delivered_by_forge',
	);

	/**
	 * The delivery evidence group (WF-6). Recorded at Completed and Released.
	 */
	public const DELIVERY = array(
		'release_method',
		'release_destination',
	);

	/**
	 * #681. The repo a piece of work belongs in, or 'none'. Written by the
	 * studio only: it is not in DEFINITION, so a client cannot set it.
	 */
	public const GITHUB = array( 'github_repo' );

	/**
	 * Which stage first requires each field, for #105 to enforce.
	 *
	 * Read as: an item may not *leave* this stage without the field. Anything
	 * absent here is optional throughout.
	 *
	 * @var array<string, string>
	 */
	public const REQUIRED_FROM = array(
		'title'            => 'future-idea',
		'problem'          => 'future-idea',
		'commercial_class' => 'triage',
		'primary_user_id'  => 'triage',
		'reviewer_id'      => 'triage',
		'deliverer_id'     => 'up-next',
		'design_url'       => 'design-process',
		'planned_due'      => 'up-next',
		// #547. Every person's date; Design by only counts with a designer.
		'design_target'    => 'up-next',
		'review_target'    => 'up-next',
		'release_target'   => 'up-next',
		'priority'         => 'up-next',
		'test_description' => 'in-development',
	);

	/**
	 * The two long fields that carry formatting: what an item is, and when it
	 * is done. Stored as HTML, and only this HTML.
	 */
	public const RICH = array( 'problem', 'acceptance_criteria', 'test_description' );

	/**
	 * The fields that hold a list of ticked lines, stored as JSON.
	 */
	public const LISTS = array( 'checklist', 'test_steps' );

	/**
	 * The most links an item carries.
	 */
	public const LINK_ROWS = 10;

	/**
	 * The formatting a rich field may hold, in the shape wp_kses() takes.
	 * Bold, italics, underline, the two kinds of list, and a link — and no
	 * attributes but the link's address.
	 */
	public const ALLOWED_HTML = array(
		'p'      => array(),
		'br'     => array(),
		'strong' => array(),
		'em'     => array(),
		'u'      => array(),
		'ul'     => array(),
		'ol'     => array(),
		'li'     => array(),
		'a'      => array( 'href' => true ),
	);

	/**
	 * A checklist row's longest line.
	 */
	public const CHECKLIST_LINE = 191;

	/**
	 * How many rows a checklist holds at most.
	 */
	public const CHECKLIST_ROWS = 10;

	/**
	 * A rich field as plain text: what "is it filled in", a search and a
	 * one-line use all read. Paragraph and line ends become newlines first, so
	 * two lines do not run into one word.
	 *
	 * @param string $html The stored value.
	 * @return string
	 */
	public static function plain( string $html ): string {
		$broken = str_replace( array( '<br>', '<br/>', '<br />', '</li>' ), "\n", str_replace( '</p>', "\n\n", $html ) );

		return trim( wp_strip_all_tags( $broken ) );
	}

	/**
	 * How an item is classified commercially (COMM-5). A free bug is one we
	 * caused; a free general item is one nobody is charged for at all.
	 */
	public const COMMERCIAL_CLASSES = array( 'chargeable', 'free-bug', 'free-general', 'unclassified' );

	/**
	 * What Released means for this item (WF-6). Recorded at Completed, because
	 * how something is delivered is decided before it is delivered.
	 */
	public const RELEASE_METHODS = array( 'software', 'content', 'design', 'infrastructure', 'non-deployment' );

	/**
	 * Priority, confirmed at Up Next.
	 */
	public const PRIORITIES = array( 'low', 'normal', 'high', 'urgent' );

	/**
	 * Every field a caller may write directly.
	 *
	 * The stage is not among them, deliberately: it is written only by the
	 * transition service, so that no edit can move work sideways past a gate.
	 *
	 * @return array<int, string>
	 */
	public static function writable(): array {
		return array_merge(
			self::DEFINITION,
			self::ACCOUNTABILITY,
			self::SUBSTITUTES,
			self::PLANNING,
			self::COMMERCIAL,
			self::DELIVERY,
			self::GITHUB,
			array( 'level', 'work_type', 'parent_id', 'checklist' )
		);
	}
}
