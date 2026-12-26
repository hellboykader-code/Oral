/* 8 · Notification de proximité (géorepérage) — ville la nuit. */
import { AbsoluteFill, useCurrentFrame } from "remotion";
import { Logo } from "../Logo";
import { Etiquette, Mots, Notification, Plan, Sfx } from "../cine";
import { BOUNCE, C, ip } from "../theme";

export const ENTRE = 70;

export const Proximite: React.FC = () => {
  const f = useCurrentFrame();
  const pin = ip(f, [8, 28], [0, 1], BOUNCE);
  return (
    <AbsoluteFill>
      <Plan clip="40746" sombre={0.35} zoom={[1.0, 1.15]} />
      <Etiquette n="04" texte="Message de proximité" />
      <Mots texte={"Il passe près\nde chez vous ?"} top={240} from={2} taille={100} sortie={ENTRE - 6} />
      {/* périmètre autour de la boutique */}
      {[0, 20, 40].map((d) => {
        const t = ((f + d) % 60) / 60;
        return (
          <div
            key={d}
            style={{
              position: "absolute",
              left: 540 - 60 - t * 300,
              top: 1240 - 60 - t * 300,
              width: 120 + t * 600,
              height: 120 + t * 600,
              borderRadius: "50%",
              border: `4px solid ${C.accent}`,
              background: "rgba(0,214,79,.06)",
              opacity: pin * (1 - t) * 0.8,
            }}
          />
        );
      })}
      <div
        style={{
          position: "absolute",
          left: 540 - 70,
          top: 1240 - 70,
          scale: pin,
          filter: `drop-shadow(0 0 40px ${C.accent})`,
        }}
      >
        <Logo size={140} />
      </div>
      <Notification
        from={ENTRE}
        top={230}
        titre="Vous êtes tout près 📍"
        texte="Votre café vous attend chez Café Lumière."
      />
      <Mots
        texte={"Il reçoit votre message.\n*Automatiquement.*"}
        top={1600}
        from={ENTRE + 18}
        taille={84}
      />
      <Sfx a={ENTRE} son="ding" vol={0.4} />
    </AbsoluteFill>
  );
};
