import { useEffect, useState } from "react";
import { toast } from "react-toastify";
import { superAdminApi } from "../../../../api/superAdminApi";
import { LIBELLES_ROLE } from "../../etablissementRoles";
import {
  modalOverlayStyle,
  modalStyle,
  modalHeaderStyle,
  modalBodyStyle,
  modalFooterStyle,
  closeButtonStyle,
  labelStyle,
  inputStyle,
  infoBoxStyle,
  buttonCloseStyle,
  buttonPrimaryStyle,
} from "../styles/modalStyles";

// Transfère un utilisateur vers un autre établissement, ou le rend indépendant ("Aucun")
const ChangerEtablissementModal = ({ userId, userName, role, etablissement, onClose, onSaved }) => {
  const [hopitaux, setHopitaux] = useState([]);
  const [loading, setLoading] = useState(false);
  const actuelId = etablissement ? String(etablissement.id) : "";
  const [choix, setChoix] = useState(actuelId);

  const estDirecteur = role === "directeur";

  useEffect(() => {
    superAdminApi
      .listHopitaux()
      .then(setHopitaux)
      .catch(() => toast.error("Impossible de charger les établissements"));
  }, []);

  const handleSubmit = async () => {
    setLoading(true);
    try {
      const data = await superAdminApi.changerEtablissement(userId, choix || null);
      toast.success(data.message);
      onSaved?.(data.user);
      onClose();
    } catch (error) {
      toast.error(error.response?.data?.message || "Modification impossible");
    } finally {
      setLoading(false);
    }
  };

  return (
    <div style={modalOverlayStyle} onClick={onClose}>
      <div style={modalStyle} onClick={(e) => e.stopPropagation()}>
        <div style={modalHeaderStyle}>
          <h2 style={{ margin: 0, fontSize: "1.2rem" }}>
            Établissement de {userName} ({LIBELLES_ROLE[role] || role})
          </h2>
          <button onClick={onClose} style={closeButtonStyle}>
            ✕
          </button>
        </div>

        <div style={modalBodyStyle}>
          <p style={{ margin: "0 0 15px 0", color: "#555" }}>
            Actuellement : <strong>{etablissement?.name ?? "Indépendant"}</strong>
          </p>

          <label style={labelStyle}>Nouvel établissement</label>
          <select
            value={choix}
            onChange={(e) => setChoix(e.target.value)}
            style={inputStyle}
            disabled={loading}
          >
            <option value="" disabled={estDirecteur}>
              {estDirecteur ? "Sélectionner un établissement" : "Aucun (indépendant)"}
            </option>
            {hopitaux.map((h) => (
              <option key={h.id} value={h.id}>
                {h.name} {h.ville ? `- ${h.ville}` : ""}
              </option>
            ))}
          </select>

          {estDirecteur && (
            <p style={{ ...infoBoxStyle, marginTop: "15px" }}>
              Un directeur doit rester rattaché à un établissement : il ne peut être que transféré.
            </p>
          )}
        </div>

        <div style={modalFooterStyle}>
          <button onClick={onClose} style={buttonCloseStyle} disabled={loading}>
            Annuler
          </button>
          <button
            onClick={handleSubmit}
            style={{
              ...buttonPrimaryStyle,
              opacity: loading || choix === actuelId || (estDirecteur && !choix) ? 0.6 : 1,
              cursor: loading || choix === actuelId || (estDirecteur && !choix) ? "not-allowed" : "pointer",
            }}
            disabled={loading || choix === actuelId || (estDirecteur && !choix)}
          >
            {loading ? "Enregistrement..." : "Enregistrer"}
          </button>
        </div>
      </div>
    </div>
  );
};

export default ChangerEtablissementModal;
