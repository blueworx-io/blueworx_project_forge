import { CLIENT_REVIEWER } from './types';
import { isAgent } from './agents';

/**
 * Whose turn a piece of work is (2026-09-24), in one place: My tasks lists it
 * for that person, and the standup and the task panel say who it waits on
 * (#420), so the three never disagree.
 */

export type Seat = 'primary' | 'designer' | 'reviewer' | 'deliverer';

/** The item fields each seat is held in. */
export const SEAT_FIELD = {
  primary: 'primary_user_id',
  designer: 'designer_id',
  reviewer: 'reviewer_id',
  deliverer: 'deliverer_id',
} as const;

/** As much of an item as the rule reads. */
export interface Seated {
  stage: string;
  prior_stage?: string | null;
  primary_user_id?: string | null;
  designer_id?: string | null;
  reviewer_id?: string | null;
  deliverer_id?: string | null;
}

/**
 * Whose move it is at a stage: the reviewer's in review, the deliverer's once
 * completed, nobody's once released, and the owner's before that. Blocked work
 * is whoever's stage it was blocked from.
 */
export function responsible( item: Seated ): Seat | null {
  const seat = seatAtStage( item );

  // #689. The agent cannot act, so its turn is its deliverer's.
  if ( null !== seat && isAgent( item[ SEAT_FIELD[ seat ] ] ) ) return 'deliverer';

  return seat;
}

/** Whether it is the agent's turn, so its deliverer is looking after it (#689). */
export function agentsTurn( item: Seated ): boolean {
  const seat = seatAtStage( item );

  return null !== seat && isAgent( item[ SEAT_FIELD[ seat ] ] );
}

/** The seat a stage belongs to, before the agent is allowed for. */
function seatAtStage( item: Seated ): Seat | null {
  const stage = 'blocked' === item.stage ? item.prior_stage ?? '' : item.stage;

  if ( 'released' === stage ) return null;
  // #391. While the client reviews, the owner keeps it, marked as waiting —
  // for the standup and the panel. My tasks leaves it out altogether (#517).
  if ( 'in-review' === stage && CLIENT_REVIEWER === item.reviewer_id ) return 'primary';
  if ( 'in-review' === stage ) return 'reviewer';
  // #736. Design Review is the reviewer's to sign off, as In Review is.
  if ( 'design-review' === stage ) return CLIENT_REVIEWER === item.reviewer_id ? 'primary' : 'reviewer';
  if ( 'completed' === stage ) return 'deliverer';
  // #409. At Design it is the Designer's, when there is one.
  if ( 'design-process' === stage && item.designer_id ) return 'designer';

  return 'primary';
}

/**
 * Who the work waits on, by name (#420): "Pending" while that seat is empty,
 * the client while they review, the Agent while it is the Agent's turn, and
 * null once there is nobody to wait on.
 */
export function waitingOn( item: Seated, names: Record< string, string > ): string | null {
  const stage = 'blocked' === item.stage ? item.prior_stage ?? '' : item.stage;

  if ( 'in-review' === stage && CLIENT_REVIEWER === item.reviewer_id ) return 'The client';

  // Its deliverer looks after it, but the work waits on the Agent (2026-11-20).
  const held = seatAtStage( item );
  const agent = null === held ? '' : item[ SEAT_FIELD[ held ] ] ?? '';
  if ( isAgent( agent ) ) return names[ agent ] ?? 'Agent';

  const seat = responsible( item );

  if ( null === seat ) return null;

  const id = item[ SEAT_FIELD[ seat ] ] ?? '';

  return '' === id ? 'Pending' : names[ id ] ?? 'Somebody';
}
