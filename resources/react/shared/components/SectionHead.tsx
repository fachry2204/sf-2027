import React from 'react';
import { sfIcon } from './SfIcon';

export const SectionHead = ({ icon, title, desc }: { icon: string; title: string; desc?: string }) => {
  const Icon = sfIcon(icon);
  return (
    <div className="sf-sec-name">
      <span className="sf-sec-icon"><Icon size={24} /></span>
      <div>
        <h4 className="h6 fw-bold mb-0">{title}</h4>
        {desc && <div className="small text-muted">{desc}</div>}
      </div>
    </div>
  );
};
