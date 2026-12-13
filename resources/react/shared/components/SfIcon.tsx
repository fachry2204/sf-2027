import React from 'react';

/** SoundFresh's own multicolour icons: public/images/sf-icons. Decorative, so hidden from screen readers. */
export const sfIcon = (name: string) => {
  const Icon: React.FC<{ size?: number; className?: string }> = ({ size = 24, className }) => (
    <img src={`/images/sf-icons/${name}.svg`} width={size} height={size} alt="" aria-hidden="true" className={className} />
  );
  return Icon;
};
