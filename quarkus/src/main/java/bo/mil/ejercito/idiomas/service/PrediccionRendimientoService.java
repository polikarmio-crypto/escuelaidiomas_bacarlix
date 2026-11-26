package bo.mil.ejercito.idiomas.service;

import jakarta.enterprise.context.ApplicationScoped;
import java.util.*;

@ApplicationScoped
public class PrediccionRendimientoService {

    public static final int N_MIN = 3;

    public static final int[] EXAMENES_NIVEL = {6, 12, 18, 24, 30, 36};

    public static final double NOTA_APROBACION = 71.0;

    public static final double UMBRAL_ALTO = 51.0;

    public static final double UMBRAL_MEDIO = 65.0;

    public static final double PENDIENTE_ALTO = -3.0;

    public static class CalificacionLibro {

        public int libro;

        public double nota;

        public CalificacionLibro() {}
        public CalificacionLibro(int libro, double nota) {
            this.libro = libro;
            this.nota = nota;
        }
    }

    public static class FilaAjuste {
        public int libro;
        public double nota;
        public double notaAjustada;
        public double residuo;
        public double residuoCuadrado;
    }

    public static class PrediccionResultado {

        public Long idEstudiante;
        public String nombreEstudiante;
        public String programa;

        public int librosEvaluados;
        public boolean datosInsuficientes;

        public double pendienteA;
        public double interceptoB;
        public String ecuacionRecta;

        public double sumX;
        public double sumY;
        public double sumX2;
        public double sumXY;

        public double ssRes;
        public double ssTot;
        public double r2;

        public int libroExamenNivel;
        public double notaProyectada;

        public String nivelRiesgo;
        public String mensajeAlerta;

        public List<FilaAjuste> tablaAjuste;
    }

    public static class PrediccionRequest {
        public Long idEstudiante;
        public String nombreEstudiante;
        public String programa;
        public List<CalificacionLibro> calificaciones;

        public Integer libroExamenNivelObjetivo;
    }

    public static class LoteRequest {
        public List<PrediccionRequest> estudiantes;
    }

    public static class LoteResultado {
        public int totalEstudiantes;
        public int datosInsuficientes;
        public int riesgoAlto;
        public int riesgoMedio;
        public int riesgoBajo;
        public List<PrediccionResultado> resultados;
        public List<PrediccionResultado> alertas;
    }

    public PrediccionResultado predecir(PrediccionRequest request) {
        if (request == null || request.calificaciones == null) {
            throw new IllegalArgumentException("Se requieren las calificaciones del estudiante.");
        }

        PrediccionResultado resultado = new PrediccionResultado();
        resultado.idEstudiante = request.idEstudiante;
        resultado.nombreEstudiante = request.nombreEstudiante;
        resultado.programa = request.programa != null ? request.programa : "Inglés";

        List<CalificacionLibro> califs = new ArrayList<>(request.calificaciones);

        califs.sort(Comparator.comparingInt(c -> c.libro));

        int n = califs.size();
        resultado.librosEvaluados = n;

        if (n < N_MIN) {
            resultado.datosInsuficientes = true;
            resultado.nivelRiesgo = "DATOS_INSUFICIENTES";
            resultado.mensajeAlerta = String.format(
                "Se requieren al menos %d libros evaluados para generar la predicción. " +
                "Actualmente el estudiante tiene %d libro(s) registrado(s).", N_MIN, n);
            return resultado;
        }

        resultado.datosInsuficientes = false;

        double sumX = 0, sumY = 0, sumXX = 0, sumXY = 0;

        for (CalificacionLibro c : califs) {
            sumX += c.libro;
            sumY += c.nota;
            sumXX += (double) c.libro * c.libro;
            sumXY += (double) c.libro * c.nota;
        }

        double delta = (n * sumXX) - (sumX * sumX);

        if (Math.abs(delta) < 1e-9) {

            resultado.datosInsuficientes = true;
            resultado.nivelRiesgo = "ERROR_CALCULO";
            resultado.mensajeAlerta = "Abscisas sin variación: todos los libros tienen el mismo número.";
            return resultado;
        }

        double a = ((n * sumXY) - (sumX * sumY)) / delta;
        double b = (sumY - (a * sumX)) / n;

        resultado.pendienteA = redondear(a, 4);
        resultado.interceptoB = redondear(b, 4);
        resultado.sumX = redondear(sumX, 2);
        resultado.sumY = redondear(sumY, 2);
        resultado.sumX2 = redondear(sumXX, 2);
        resultado.sumXY = redondear(sumXY, 2);
        resultado.ecuacionRecta = String.format("y = %.4fx %s %.4f",
            resultado.pendienteA,
            resultado.interceptoB >= 0 ? "+" : "-",
            Math.abs(resultado.interceptoB));

        double mediaY = sumY / n;

        double ssRes = 0.0;
        double ssTot = 0.0;
        List<FilaAjuste> tabla = new ArrayList<>();

        for (CalificacionLibro c : califs) {
            FilaAjuste fila = new FilaAjuste();
            fila.libro = c.libro;
            fila.nota = c.nota;
            fila.notaAjustada = redondear(a * c.libro + b, 2);
            fila.residuo = redondear(c.nota - fila.notaAjustada, 2);
            fila.residuoCuadrado = redondear(fila.residuo * fila.residuo, 4);

            ssRes += (c.nota - (a * c.libro + b)) * (c.nota - (a * c.libro + b));
            ssTot += (c.nota - mediaY) * (c.nota - mediaY);

            tabla.add(fila);
        }

        resultado.ssRes = redondear(ssRes, 4);
        resultado.ssTot = redondear(ssTot, 4);

        if (Math.abs(ssTot) < 1e-9) {
            resultado.r2 = 1.0;
        } else {
            resultado.r2 = redondear(1.0 - (ssRes / ssTot), 4);
        }

        resultado.tablaAjuste = tabla;

        int ultimoLibroEvaluado = califs.get(califs.size() - 1).libro;
        int xp;

        if (request.libroExamenNivelObjetivo != null) {
            xp = request.libroExamenNivelObjetivo;
        } else {
            xp = calcularSiguienteExamenNivel(ultimoLibroEvaluado);
        }

        resultado.libroExamenNivel = xp;

        double yp = a * xp + b;
        yp = Math.min(100.0, Math.max(0.0, yp));
        resultado.notaProyectada = redondear(yp, 2);

        clasificarRiesgo(resultado, a, yp);

        return resultado;
    }

    public LoteResultado recalcularLote(LoteRequest request) {
        if (request == null || request.estudiantes == null) {
            throw new IllegalArgumentException("Se requiere la lista de estudiantes para el recálculo por lotes.");
        }

        LoteResultado lote = new LoteResultado();
        lote.totalEstudiantes = request.estudiantes.size();
        lote.datosInsuficientes = 0;
        lote.riesgoAlto = 0;
        lote.riesgoMedio = 0;
        lote.riesgoBajo = 0;
        lote.resultados = new ArrayList<>();
        lote.alertas = new ArrayList<>();

        for (PrediccionRequest est : request.estudiantes) {
            PrediccionResultado res = predecir(est);
            lote.resultados.add(res);

            if (res.datosInsuficientes) {
                lote.datosInsuficientes++;
            } else {
                switch (res.nivelRiesgo) {
                    case "ALTO":
                        lote.riesgoAlto++;
                        lote.alertas.add(res);
                        break;
                    case "MEDIO":
                        lote.riesgoMedio++;
                        lote.alertas.add(res);
                        break;
                    case "BAJO":
                        lote.riesgoBajo++;
                        break;
                }
            }
        }

        return lote;
    }

    public PrediccionResultado casoValidacionH3() {
        PrediccionRequest request = new PrediccionRequest();
        request.idEstudiante = 0L;
        request.nombreEstudiante = "Caso Hipotético H3 (Tabla 5.3)";
        request.programa = "Inglés";
        request.libroExamenNivelObjetivo = 12;

        request.calificaciones = new ArrayList<>();
        request.calificaciones.add(new CalificacionLibro(1, 78));
        request.calificaciones.add(new CalificacionLibro(2, 74));
        request.calificaciones.add(new CalificacionLibro(3, 75));
        request.calificaciones.add(new CalificacionLibro(4, 68));
        request.calificaciones.add(new CalificacionLibro(5, 66));
        request.calificaciones.add(new CalificacionLibro(6, 61));

        return predecir(request);
    }

    private int calcularSiguienteExamenNivel(int ultimoLibroEvaluado) {
        for (int xp : EXAMENES_NIVEL) {
            if (xp > ultimoLibroEvaluado) {
                return xp;
            }
        }

        return 36;
    }

    private void clasificarRiesgo(PrediccionResultado resultado, double a, double yp) {
        if (yp < UMBRAL_ALTO || a < PENDIENTE_ALTO) {
            resultado.nivelRiesgo = "ALTO";
            StringBuilder msg = new StringBuilder("⚠️ RIESGO ALTO DE DESERCIÓN — ");
            List<String> razones = new ArrayList<>();
            if (yp < UMBRAL_ALTO) {
                razones.add(String.format("nota proyectada (%.2f) inferior al umbral de %d puntos", yp, (int) UMBRAL_ALTO));
            }
            if (a < PENDIENTE_ALTO) {
                razones.add(String.format("pendiente de rendimiento (%.4f) indica pérdida mayor a %.1f puntos por libro", a, Math.abs(PENDIENTE_ALTO)));
            }
            msg.append(String.join(" y ", razones));
            msg.append(". Se recomienda intervención pedagógica inmediata del Jefe Académico antes del examen de nivel del libro ");
            msg.append(resultado.libroExamenNivel).append(".");
            resultado.mensajeAlerta = msg.toString();

        } else if (yp < UMBRAL_MEDIO || a < 0) {
            resultado.nivelRiesgo = "MEDIO";
            StringBuilder msg = new StringBuilder("⚡ RIESGO MEDIO — ");
            List<String> razones = new ArrayList<>();
            if (yp < UMBRAL_MEDIO) {
                razones.add(String.format("nota proyectada (%.2f) por debajo de %d puntos", yp, (int) UMBRAL_MEDIO));
            }
            if (a < 0) {
                razones.add(String.format("tendencia descendente (pendiente %.4f)", a));
            }
            msg.append(String.join(" y ", razones));
            msg.append(". Se sugiere seguimiento académico reforzado y tutoría complementaria.");
            resultado.mensajeAlerta = msg.toString();

        } else {
            resultado.nivelRiesgo = "BAJO";
            resultado.mensajeAlerta = String.format(
                "✅ RIESGO BAJO — Trayectoria estable o ascendente (pendiente %.4f). " +
                "Nota proyectada de %.2f puntos para el examen de nivel del libro %d. " +
                "El estudiante avanza dentro del rango esperado.",
                a, yp, resultado.libroExamenNivel);
        }
    }

    private double redondear(double valor, int decimales) {
        double factor = Math.pow(10, decimales);
        return Math.round(valor * factor) / factor;
    }
}
