import React from 'react';
import { slots, t } from '../../../shared/lib/i18n';

/**
 * The post-term termination clause the requester accepts. Legal copy: one
 * whole-sentence key so each language orders it freely (Indonesian puts
 * "berlaku" before the term); :months and :term are filled with bold text.
 * Mirrors resources/views/v2/publishing/partials/post-term-clause.blade.php.
 */
export const PostTermClause: React.FC = () => (
  <em>
    {slots(
      t('If the Author/Composer intends to terminate the management service of the Song Work before the expiration of the Agreement Term, such termination shall become effective :months after the termination request submitted by the Author/Composer has been approved by the Parties. During that period, the Song Work remains under Soundfresh\'s management and the Parties remain bound by the provisions of the Agreement (:term applies)'),
    ).map((part, i) => {
      if (typeof part === 'string') return <React.Fragment key={i}>{part}</React.Fragment>;
      if (part.slot === 'months') return <strong key={i}>{t('twelve (12) months')}</strong>;
      if (part.slot === 'term') return <strong key={i}>{t('“Post-Term Period”')}</strong>;
      return <React.Fragment key={i}>{`:${part.slot}`}</React.Fragment>;
    })}
  </em>
);
