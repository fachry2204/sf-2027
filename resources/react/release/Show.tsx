import { useEffect, useState } from 'react';
import {
  fetchReleaseDetail,
  type ReleaseDetail,
} from '../shared/api/releaseApi';
import { intlLocale, t } from '../shared/lib/i18n';

const STATUS_LABELS: Record<string, string> = {
  draft: 'Draft',
  pending: 'Pending',
  review: 'Under Review',
  uploading: 'Uploading',
  released: 'Published',
  rejected: 'Rejected',
  revision: 'Revision',
};

const STATUS_BADGE: Record<string, string> = {
  draft: 'bg-secondary',
  pending: 'bg-warning text-dark',
  review: 'bg-warning text-dark',
  uploading: 'bg-info text-dark',
  released: 'bg-success',
  rejected: 'bg-danger',
  revision: 'bg-warning text-dark',
};

function statusBadge(status: string) {
  const className = STATUS_BADGE[status] ?? 'bg-secondary';
  return (
    <span className={`badge ${className}`}>
      {STATUS_LABELS[status] ?? status}
    </span>
  );
}

function formatDate(value: string | null) {
  if (!value) return '-';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return date.toLocaleDateString(intlLocale(), { month: 'long', day: 'numeric', year: 'numeric' });
}

function artistNames(artists: { name: string }[]) {
  return artists.map((a) => a.name).join(', ') || '-';
}

export default function Show({ recordId = null }: { recordId?: number | null }) {
  const [detail, setDetail] = useState<ReleaseDetail | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!recordId) return;
    let active = true;

    fetchReleaseDetail(recordId)
      .then((data) => {
        if (active) setDetail(data);
      })
      .catch((e: unknown) => {
        if (active) setError(e instanceof Error ? e.message : t('Unable to load release.'));
      });

    return () => {
      active = false;
    };
  }, [recordId]);

  if (error) {
    return <div className="alert alert-danger">{error}</div>;
  }

  if (!detail) {
    return <div className="text-muted">{t('Loading release…')}</div>;
  }

  const isMutable = detail.status === 'draft' || detail.status === 'rejected';
  const editUrl = `/v2/releases/${detail.id}/edit`;

  return (
    <div className="row pb-5">
      <div className="col-md-4 text-center">
        {detail.cover.url ? (
          <img
            className="img-fluid rounded mb-3"
            style={{ maxWidth: 300 }}
            src={detail.cover.url}
            alt={t('Album Cover')}
            onError={(e) => {
              (e.target as HTMLImageElement).src = '/build/images/album-placeholder.webp';
            }}
          />
        ) : (
          <img
            className="img-fluid rounded mb-3"
            style={{ maxWidth: 300 }}
            src="/build/images/album-placeholder.webp"
            alt={t('Album Cover')}
          />
        )}
        {isMutable && (
          <a href={editUrl} className="btn btn-outline-primary btn-sm">
            {t('Edit Release')}
          </a>
        )}
      </div>

      <div className="col-md-8">
        <h2 className="fw-bold">{detail.title || t('Untitled Release')}</h2>
        <p className="text-muted mb-1">{artistNames(detail.primaryartists)}</p>
        <div className="mb-3">{statusBadge(detail.status)}</div>

        {detail.reason && (
          <div className="alert alert-danger">
            <strong>{t('Rejection Reason')}</strong>
            <div>{detail.reason}</div>
          </div>
        )}

        <table className="table table-borderless">
          <tbody>
            <tr>
              <td>{t('Type')}</td>
              <td>{detail.type === 'single' ? t('Single') : t('Album')}</td>
            </tr>
            <tr>
              <td>{t('Planned Release Date')}</td>
              <td>{formatDate(detail.releaseon)}</td>
            </tr>
            {detail.releaseddate && (
              <tr>
                <td>{t('Original Release Date')}</td>
                <td>{formatDate(detail.releaseddate)}</td>
              </tr>
            )}
            {detail.tiktok_ytmusic_rerelease_date && (
              <tr>
                <td>{t('TikTok & YouTube Music Pre-Release Date')}</td>
                <td>{formatDate(detail.tiktok_ytmusic_rerelease_date)}</td>
              </tr>
            )}
            <tr>
              <td>UPC</td>
              <td>{detail.upc || '-'}</td>
            </tr>
            {detail.aggregator && (
              <tr>
                <td>{t('Aggregator')}</td>
                <td>{detail.aggregator}</td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      {detail.tracks.length > 0 && (
        <div className="col-12 mt-4">
          <h4>{t('Track Information')}</h4>
          {detail.tracks.map((track, index) => (
            <div className="card mb-3" key={track.id}>
              <div className="card-body">
                <div className="fw-bold">
                  {index + 1}. {track.title}
                </div>
                <div className="text-muted mb-2">{artistNames(track.primaryartists)}</div>
                {track.fullAudio.url && (
                  <div className="mb-2">
                    <span className="fw-bold">{t('Full Track')}</span>
                    <audio preload="none" controls src={track.fullAudio.url} className="w-100" />
                  </div>
                )}
                {track.trimmedAudio.url && (
                  <div>
                    <span className="fw-bold">{t('TikTok Reference')}</span>
                    <audio preload="none" controls src={track.trimmedAudio.url} className="w-100" />
                  </div>
                )}
              </div>
            </div>
          ))}
        </div>
      )}

      {detail.histories.length > 0 && (
        <div className="col-12 mt-4">
          <h4>{t('Release History')}</h4>
          <ul className="list-unstyled">
            {detail.histories.map((history, index) => (
              <li key={index} className="mb-2">
                <div>{history.message}</div>
                <small className="text-muted">{formatDate(history.created_at)}</small>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  );
}
