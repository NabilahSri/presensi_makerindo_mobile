allprojects {
    repositories {
        google()
        mavenCentral()
    }
}

val newBuildDir: Directory =
    rootProject.layout.buildDirectory
        .dir("../../build")
        .get()
rootProject.layout.buildDirectory.value(newBuildDir)

subprojects {
    val newSubprojectBuildDir: Directory = newBuildDir.dir(project.name)
    project.layout.buildDirectory.value(newSubprojectBuildDir)
}
subprojects {
    project.evaluationDependsOn(":app")
}

subprojects {
    if (project.name != "app") {
        tasks.withType(org.jetbrains.kotlin.gradle.tasks.KotlinJvmCompile::class.java)
            .configureEach {
                val matchingJavaTaskName = name.replace("Kotlin", "JavaWithJavac")
                compilerOptions.jvmTarget.set(
                    project.provider {
                        val javaTask =
                            (project.tasks.findByName(matchingJavaTaskName) as? JavaCompile)
                                ?: project.tasks.withType(JavaCompile::class.java).firstOrNull()
                        val rawTarget = javaTask?.targetCompatibility ?: "17"
                        org.jetbrains.kotlin.gradle.dsl.JvmTarget.fromTarget(rawTarget)
                    }
                )
            }
    }
}

tasks.register<Delete>("clean") {
    delete(rootProject.layout.buildDirectory)
}
