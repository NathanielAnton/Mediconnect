import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { toast } from "react-toastify";
import { superAdminApi } from "../../../../api/superAdminApi";
import {
  extensionAcceptee,
  lireFichierImport,
  telechargerModeleImport,
} from "../../../../utils/importEtablissements";
import styles from "../../SuperAdminPages.module.css";
import importStyles from "./ImportEtablissementsSuperAdmin.module.css";

const ROUTE_LISTE = "/super-admin/etablissements";

// Une erreur de validation Laravel porte un message générique : on affiche le premier détail.
const messageErreur = (erreur, defaut) => {
  const donnees = erreur.response?.data;
  const premierDetail = donnees?.errors ? Object.values(donnees.errors)[0]?.[0] : null;
  return premierDetail || donnees?.message || defaut;
};

const Compteur = ({ valeur, libelle }) => (
  <div className={importStyles.compteur}>
    <div className={importStyles.compteurValeur}>{valeur}</div>
    <div className={importStyles.compteurLibelle}>{libelle}</div>
  </div>
);

const ImportEtablissementsSuperAdmin = () => {
  const navigate = useNavigate();
  const [regles, setRegles] = useState(null);
  const [fichier, setFichier] = useState(null);
  const [contenu, setContenu] = useState(null);
  const [rapport, setRapport] = useState(null);
  const [analyse, setAnalyse] = useState(false);
  const [importation, setImportation] = useState(false);

  useEffect(() => {
    superAdminApi
      .getImportEtablissementsRegles()
      .then(setRegles)
      .catch(() => toast.error("Impossible de charger les règles d'import"));
  }, []);

  const choisirFichier = (evenement) => {
    const choisi = evenement.target.files?.[0] ?? null;
    setRapport(null);
    setContenu(null);

    if (choisi && !extensionAcceptee(choisi)) {
      toast.error("Format non accepté : utilisez un fichier .csv ou .xlsx");
      evenement.target.value = "";
      setFichier(null);
      return;
    }

    setFichier(choisi);
  };

  const analyserFichier = async () => {
    setAnalyse(true);

    try {
      const donnees = await lireFichierImport(fichier);

      if (donnees.lignes.length > regles.max_lignes) {
        toast.error(`Le fichier dépasse la limite de ${regles.max_lignes} lignes`);
        return;
      }

      setContenu(donnees);
      setRapport(await superAdminApi.analyserImportEtablissements(donnees));
    } catch (erreur) {
      toast.error(messageErreur(erreur, "Fichier illisible ou analyse impossible"));
    } finally {
      setAnalyse(false);
    }
  };

  const valider = async () => {
    setImportation(true);

    try {
      const reponse = await superAdminApi.importerEtablissements(contenu);
      toast.success(reponse.message);
      navigate(ROUTE_LISTE);
    } catch (erreur) {
      if (erreur.response?.status === 422 && erreur.response.data.rapport) {
        setRapport(erreur.response.data.rapport);
      }
      toast.error(messageErreur(erreur, "Import impossible"));
    } finally {
      setImportation(false);
    }
  };

  if (!regles) {
    return <div className={styles.loading}>Chargement...</div>;
  }

  const colonnes = regles.colonnes;

  return (
    <div className={styles.page}>
      <div className={styles.header}>
        <div>
          <h1 className={styles.title}>Import d'établissements</h1>
          <p className={styles.subtitle}>Analysez un fichier CSV ou Excel avant d'ajouter les établissements.</p>
        </div>
        <button type="button" className={styles.secondaryButton} onClick={() => navigate(ROUTE_LISTE)}>
          Retour à la liste
        </button>
      </div>

      <section className={styles.section}>
        <h2 className={styles.sectionTitle}>Règles du fichier</h2>
        <p className={styles.muted}>
          Une ligne d'en-tête est obligatoire (ligne 1). Les colonnes sont reconnues par leur nom, dans l'ordre de votre
          choix ; une colonne inconnue est ignorée. Maximum {regles.max_lignes} lignes. Un établissement est un doublon
          s'il a le même nom et la même ville, sans tenir compte de la casse ni des espaces.
        </p>

        <div className={styles.tableWrapper}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Colonne</th>
                <th>Obligatoire</th>
                <th>Type</th>
                <th>Longueur max</th>
                <th>Noms acceptés dans l'en-tête</th>
              </tr>
            </thead>
            <tbody>
              {colonnes.map((colonne) => (
                <tr key={colonne.cle}>
                  <td>
                    <strong>{colonne.libelle}</strong>
                  </td>
                  <td>
                    <span className={colonne.obligatoire ? styles.badgeOk : styles.badge}>
                      {colonne.obligatoire ? "Oui" : "Non"}
                    </span>
                  </td>
                  <td>{colonne.type}</td>
                  <td>{colonne.max}</td>
                  <td>{colonne.entetes.join(", ")}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        <div className={importStyles.actions}>
          <button type="button" className={styles.secondaryButton} onClick={() => telechargerModeleImport(colonnes)}>
            Télécharger le modèle CSV
          </button>
        </div>
      </section>

      <section className={styles.section}>
        <h2 className={styles.sectionTitle}>Fichier à importer</h2>
        <div className={importStyles.zoneFichier}>
          <input type="file" accept=".csv,.xlsx" onChange={choisirFichier} />
          <button
            type="button"
            className={styles.primaryButton}
            onClick={analyserFichier}
            disabled={!fichier || analyse}
          >
            {analyse ? "Analyse..." : "Analyser le fichier"}
          </button>
        </div>
      </section>

      {rapport && (
        <section className={styles.section}>
          <h2 className={styles.sectionTitle}>Rapport d'analyse</h2>

          <div className={importStyles.compteurs}>
            <Compteur valeur={rapport.nb_lignes} libelle="Lignes lues" />
            <Compteur valeur={rapport.nb_valides} libelle="Lignes valides" />
            <Compteur valeur={rapport.nb_erreurs} libelle="Lignes en erreur" />
          </div>

          {rapport.valide ? (
            <p className={importStyles.bilanValide}>
              Fichier valide : {rapport.nb_valides} établissement(s) prêt(s) à être importé(s).
            </p>
          ) : (
            <p className={importStyles.bilanRefus}>
              Fichier refusé : corrigez les erreurs ci-dessous, puis relancez l'analyse.
            </p>
          )}

          {rapport.erreurs_fichier.length > 0 && (
            <ul className={importStyles.listeErreurs}>
              {rapport.erreurs_fichier.map((message) => (
                <li key={message}>{message}</li>
              ))}
            </ul>
          )}

          {rapport.colonnes_inconnues.length > 0 && (
            <p className={importStyles.alerte}>Colonnes ignorées : {rapport.colonnes_inconnues.join(", ")}</p>
          )}

          {rapport.lignes.length > 0 && (
            <div className={importStyles.apercu}>
              <table className={styles.table}>
                <thead>
                  <tr>
                    <th>Ligne</th>
                    <th>Statut</th>
                    {colonnes.map((colonne) => (
                      <th key={colonne.cle}>{colonne.libelle}</th>
                    ))}
                    <th>Problèmes</th>
                  </tr>
                </thead>
                <tbody>
                  {rapport.lignes.map((ligne) => {
                    const colonnesEnErreur = new Set(ligne.erreurs.map((erreur) => erreur.colonne));

                    return (
                      <tr key={ligne.numero} className={ligne.erreurs.length > 0 ? importStyles.ligneRefusee : undefined}>
                        <td>{ligne.numero}</td>
                        <td>
                          <span className={ligne.erreurs.length > 0 ? styles.badgeDanger : styles.badgeOk}>
                            {ligne.erreurs.length > 0 ? "Erreur" : "Valide"}
                          </span>
                        </td>
                        {colonnes.map((colonne) => (
                          <td
                            key={colonne.cle}
                            className={colonnesEnErreur.has(colonne.cle) ? importStyles.celluleErreur : undefined}
                          >
                            {ligne.donnees[colonne.cle] ?? "—"}
                          </td>
                        ))}
                        <td>
                          {ligne.erreurs.length > 0 && (
                            <ul className={importStyles.messages}>
                              {ligne.erreurs.map((erreur) => (
                                <li key={erreur.colonne}>{erreur.message}</li>
                              ))}
                            </ul>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          )}

          <div className={importStyles.actions}>
            <p className={importStyles.noteValidation}>
              Aucun établissement n'est importé tant que le fichier contient une erreur.
            </p>
            <button type="button" className={styles.primaryButton} onClick={valider} disabled={!rapport.valide || importation}>
              {importation ? "Import..." : "Valider l'import"}
            </button>
          </div>
        </section>
      )}
    </div>
  );
};

export default ImportEtablissementsSuperAdmin;
