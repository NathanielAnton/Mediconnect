import { useState, useEffect, useCallback } from "react";
import { toast } from "react-toastify";
import { superAdminApi } from "../../../../api/superAdminApi";
import ChangerEtablissementModal from "../../dashboard/modals/ChangerEtablissementModal";
import { LIBELLES_ROLE } from "../../etablissementRoles";
import {
  modalOverlayStyle,
  largeModalStyle,
  modalHeaderStyle,
  modalBodyStyle,
  modalFooterStyle,
  closeButtonStyle,
  buttonCloseStyle,
} from "../../dashboard/styles/modalStyles";

const boutonChangerStyle = {
  padding: "6px 12px",
  backgroundColor: "#7c3aed",
  color: "white",
  border: "none",
  borderRadius: "4px",
  cursor: "pointer",
  fontWeight: "500",
};

// Membres rattachés à un établissement (médecins, secrétaires, gestionnaires, directeurs) :
// chacun peut être transféré dans un autre établissement ou rendu indépendant.
const PersonnelEtablissementModal = ({ hopitalId, hopitalName, onClose, onChanged }) => {
  const [personnel, setPersonnel] = useState([]);
  const [loading, setLoading] = useState(true);
  const [membreChoisi, setMembreChoisi] = useState(null);

  const fetchPersonnel = useCallback(async () => {
    setLoading(true);
    try {
      setPersonnel(await superAdminApi.listEtablissementPersonnel(hopitalId));
    } catch (error) {
      console.error("Erreur lors du chargement du personnel:", error);
      toast.error("Erreur lors du chargement du personnel");
    } finally {
      setLoading(false);
    }
  }, [hopitalId]);

  useEffect(() => {
    fetchPersonnel();
  }, [fetchPersonnel]);

  const handleSaved = async () => {
    await fetchPersonnel();
    onChanged?.();
  };

  return (
    <>
      <div style={modalOverlayStyle}>
        <div style={largeModalStyle}>
          <div style={modalHeaderStyle}>
            <h2>Personnel de {hopitalName}</h2>
            <button onClick={onClose} style={closeButtonStyle}>
              ✕
            </button>
          </div>
          <div style={modalBodyStyle}>
            <p style={{ color: "#666", marginTop: 0 }}>
              Transférez un membre dans un autre établissement ou rendez-le indépendant.
            </p>
            {loading ? (
              <div style={{ textAlign: "center", padding: "20px" }}>Chargement...</div>
            ) : personnel.length === 0 ? (
              <p style={{ color: "#999" }}>Aucun membre rattaché à cet établissement</p>
            ) : (
              <table style={{ width: "100%", borderCollapse: "collapse" }}>
                <thead>
                  <tr style={{ borderBottom: "2px solid #ddd", textAlign: "left" }}>
                    <th style={{ padding: "8px" }}>Nom</th>
                    <th style={{ padding: "8px" }}>Email</th>
                    <th style={{ padding: "8px" }}>Rôle</th>
                    <th style={{ padding: "8px" }}>Action</th>
                  </tr>
                </thead>
                <tbody>
                  {personnel.map((m) => (
                    <tr key={`${m.role}-${m.id}`} style={{ borderBottom: "1px solid #eee" }}>
                      <td style={{ padding: "8px" }}>{m.name}</td>
                      <td style={{ padding: "8px" }}>{m.email}</td>
                      <td style={{ padding: "8px" }}>{LIBELLES_ROLE[m.role] || m.role}</td>
                      <td style={{ padding: "8px" }}>
                        <button onClick={() => setMembreChoisi(m)} style={boutonChangerStyle}>
                          Changer
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>
          <div style={modalFooterStyle}>
            <button onClick={onClose} style={buttonCloseStyle}>
              Fermer
            </button>
          </div>
        </div>
      </div>

      {membreChoisi && (
        <ChangerEtablissementModal
          userId={membreChoisi.id}
          userName={membreChoisi.name}
          role={membreChoisi.role}
          etablissement={{ id: hopitalId, name: hopitalName }}
          onClose={() => setMembreChoisi(null)}
          onSaved={handleSaved}
        />
      )}
    </>
  );
};

export default PersonnelEtablissementModal;
