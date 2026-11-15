import { useState, useEffect, useCallback } from "react";
import { useNavigate } from "react-router-dom";
import axiosInstance from "../../../api/axios";
import { toast } from "react-toastify";
import EtablissementsDataTable from "./tables/EtablissementsDataTable";
import HopitalMedecinsModal from "./modals/HopitalMedecinsModal";
import PersonnelEtablissementModal from "./modals/PersonnelEtablissementModal";
import styles from "../dashboard/DashboardSuperAdmin.module.css";
import pagesStyles from "../SuperAdminPages.module.css";

const EtablissementsSuperAdmin = () => {
  const navigate = useNavigate();
  const [hopitaux, setHopitaux] = useState([]);
  const [loading, setLoading] = useState(true);
  const [selectedHopitalId, setSelectedHopitalId] = useState(null);
  const [personnelHopitalId, setPersonnelHopitalId] = useState(null);

  const fetchHopitaux = useCallback(async () => {
    try {
      const res = await axiosInstance.get("/super-admin/etablissements");
      setHopitaux(res.data.hopitaux || []);
    } catch (error) {
      console.error("Erreur:", error);
      if (error.response?.status === 403) {
        toast.error("Accès refusé - Réservé aux Super Admins");
        navigate("/login");
      } else {
        toast.error("Erreur lors du chargement des établissements");
      }
    } finally {
      setLoading(false);
    }
  }, [navigate]);

  useEffect(() => {
    fetchHopitaux();
  }, [fetchHopitaux]);

  const selectedHopital = hopitaux.find((h) => String(h.id) === String(selectedHopitalId));
  const personnelHopital = hopitaux.find((h) => String(h.id) === String(personnelHopitalId));

  if (loading) {
    return <div className={styles.loading}>Chargement...</div>;
  }

  return (
    <div className={styles.container}>
      <div className={styles.header}>
        <h1>🏥 Établissements</h1>
        <button
          type="button"
          className={pagesStyles.primaryButton}
          onClick={() => navigate("/super-admin/etablissements/import")}
        >
          Import
        </button>
      </div>

      <div className={styles.section}>
        <h2 style={{ marginTop: 0 }}>Tous les établissements</h2>
        <p style={{ color: "#666", marginTop: "-8px" }}>
          Masquer un établissement le retire des pages publiques et masque automatiquement tous ses
          médecins. Personne ne peut prendre rendez-vous avec un médecin masqué.
        </p>
        <EtablissementsDataTable
          hopitaux={hopitaux}
          onOpenMedecins={(id) => setSelectedHopitalId(id)}
          onOpenPersonnel={(id) => setPersonnelHopitalId(id)}
        />
      </div>

      {selectedHopitalId && selectedHopital && (
        <HopitalMedecinsModal
          hopitalId={selectedHopitalId}
          hopitalName={selectedHopital.name}
          onClose={() => setSelectedHopitalId(null)}
          onChanged={fetchHopitaux}
        />
      )}

      {personnelHopitalId && personnelHopital && (
        <PersonnelEtablissementModal
          hopitalId={personnelHopitalId}
          hopitalName={personnelHopital.name}
          onClose={() => setPersonnelHopitalId(null)}
          onChanged={fetchHopitaux}
        />
      )}
    </div>
  );
};

export default EtablissementsSuperAdmin;
