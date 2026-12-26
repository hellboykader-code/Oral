/* Marque Fidelo : pastille verte, F noir, point blanc (mêmes tracés que l'app). */
export const Logo: React.FC<{ size: number }> = ({ size }) => (
  <svg width={size} height={size} viewBox="0 0 32 32">
    <circle cx={16} cy={16} r={15} fill="#00d64f" />
    <path d="M11 8h11v3.6h-7v3.4h5v3.5h-5V24h-4z" fill="#000000" />
    <circle cx={22} cy={16.8} r={2.1} fill="#ffffff" />
  </svg>
);
